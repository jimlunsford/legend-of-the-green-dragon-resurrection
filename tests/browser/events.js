// Maintenance task 64: events, the outhouses, Audrey in the village and Seth's song in Chromium. Run by events.py, which installs the game, makes the
// player and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may
// skip in CI").  node events.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_EVENTS_PICTURES;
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
    // A used form is answered with status 409, as the game answers it.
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
  const press = (selector) => async (page) => {
    if (await page.locator(selector).count() === 0) throw new Error(`no ${selector} at ${page.url()}: ` + (await page.locator('main').textContent()).replace(/\s+/g, ' ').slice(0, 400));
    await Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]);
  };
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const state = (fields, values = []) => [`UPDATE accounts SET ${fields} WHERE acctid=4`, values];
  const setting = (name, value) => ["REPLACE INTO settings (setting,value) VALUES (?,?)", [name, String(value)]];
  const pref = (module, name, value) => ['REPLACE INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,4,?)', [module, name, String(value)]];
  const calm = [
    state("name='Yeoman Rowan',title='Yeoman',race='Human',specialty='MP',sex=0,level=8,dragonkills=0,dragonpoints='a:0:{}',alive=1,hitpoints=73,maxhitpoints=96,attack=16,defense=16,"
      + "weapon='Broadsword',weapondmg=8,armor='Chain Mail',armordef=8,gold=1457,goldinbank=0,gems=5,experience=5075,turns=60,spirits=0,charm=10,hashorse=0,badguy='',bufflist='a:0:{}',"
      + "companions='a:0:{}',specialinc='',specialmisc='',location='Degolburg'"),
    ["DELETE FROM module_userprefs WHERE userid=4 AND modulename IN ('outhouse','sethsong','crazyaudrey','drinks')", []],
    ["DELETE FROM module_userprefs WHERE userid=4 AND modulename='cities' AND setting IN ('paidcost','destination','traveltoday')", []],
    pref('specialtymysticpower', 'skill', 9), pref('specialtymysticpower', 'uses', 9), setting('crawl_seed', 1), setting('crawl_met', ''),
    ["UPDATE modules SET active=0 WHERE modulename='cities'", []],
  ];
  const waits = (module) => state('specialinc=?', ['module:' + module]);
  const forest = go('forest.php');
  const button = (address) => press(`form[action="${address}"] button`);
  const ends = (op) => then(forest, button('forest.php?op=' + op));
  const search = then(forest, press('.rz-next-main button'));
  const ROAD = 'runmodule.php?module=cities&op=';
  // A village's address shows the travel page since maintenance task 66: its row's button, whose address carries the menu's
  // counter after the village, sets out.
  const trip = then(go(ROAD + 'travel&city=Qexelcrag'), press(`form[action^="${ROAD}travel&city=Qexelcrag&"] button`));
  const OUTHOUSE = 'runmodule.php?module=outhouse';
  const AUDREY = 'runmodule.php?module=crazyaudrey&op=';
  const SETH = 'runmodule.php?module=sethsong';
  const doors = go(OUTHOUSE);
  const inside = (door) => then(doors, button(`${OUTHOUSE}&op=${door}`));
  const leaves = (door, end) => then(inside(door), button(`${OUTHOUSE}&op=${end}`));
  const pet = then(go('village.php'), press(`form[action^="${AUDREY}pet"] button`));
  const game = then(pet, go(AUDREY + 'baskets'), button(AUDREY + 'play'));
  const song = then(go('inn.php'), press(`form[action^="${SETH}"] button`));
  const dice = (seed) => setting('crawl_seed', seed);
  const met = (module) => setting('crawl_met', module);
  const road = ["UPDATE modules SET active=1 WHERE modulename='cities'", []];
  // Every page: how it is reached, and what it needs first.
  const cases = {
    'fairy': [forest, [waits('fairy')]], 'fairy-nogem': [forest, [waits('fairy'), state('gems=0')]], 'foilwench': [forest, [waits('foilwench')]], 'stream': [forest, [waits('glowingstream')]],
    'mine': [forest, [waits('goldmine')]], 'mine-nofights': [forest, [waits('goldmine'), state('turns=0')]], 'audrey': [forest, [waits('crazyaudrey')]], 'gold-waits': [forest, [waits('findgold')]],
    'gold': [search, [met('findgold')]], 'gem': [search, [met('findgem')]],
    'fairy-gift': [ends('give'), [waits('fairy')]], 'fairy-dust': [ends('give'), [waits('fairy'), state('gems=0')]], 'fairy-walk': [ends('dont'), [waits('fairy')]],
    'foilwench-parchment': [ends('give'), [waits('foilwench')]], 'foilwench-out': [ends('give'), [waits('foilwench'), state('gems=0')]],
    'stream-invigorated': [ends('drink'), [waits('glowingstream'), dice(15)]], 'stream-perceptive': [ends('drink'), [waits('glowingstream'), dice(8)]], 'stream-energetic': [ends('drink'), [waits('glowingstream'), dice(1)]],
    'stream-healthy': [ends('drink'), [waits('glowingstream'), dice(2)]], 'stream-narrow': [ends('drink'), [waits('glowingstream'), dice(5)]], 'stream-dead': [ends('drink'), [waits('glowingstream'), dice(4)]],
    'mine-skull': [ends('mine'), [waits('goldmine'), dice(6)]], 'mine-gold': [ends('mine'), [waits('goldmine'), dice(2)]], 'mine-gems': [ends('mine'), [waits('goldmine'), dice(4)]],
    'mine-lode': [ends('mine'), [waits('goldmine'), dice(24)]], 'mine-close': [ends('mine'), [waits('goldmine'), dice(47)]], 'mine-crushed': [ends('mine'), [waits('goldmine'), dice(1)]],
    'mine-tired': [ends('mine'), [waits('goldmine'), state('turns=0')]],
    'audrey-two': [ends('play'), [waits('crazyaudrey'), dice(4)]], 'audrey-three': [ends('play'), [waits('crazyaudrey'), dice(28)]], 'audrey-hedgehogs': [ends('play'), [waits('crazyaudrey'), dice(65)]],
    'audrey-none': [ends('play'), [waits('crazyaudrey'), dice(1)]],
    'road-gold': [trip, [met('findgold'), road]], 'road-stream': [trip, [met('glowingstream'), road]], 'road-stream-end': [then(trip, button(ROAD + 'drink')), [met('glowingstream'), road]],
    'doors': [doors], 'doors-short': [doors, [state('gold=2')]], 'inside-private': [inside('pay')], 'inside-public': [inside('free')], 'washed': [leaves('pay', 'washpay'), [dice(3)]], 'stinky': [leaves('free', 'nowash')],
    'doors-again': [doors, [pref('outhouse', 'usedouthouse', 1)]],
    'zoo': [pet], 'zoo-broke': [pet, [state('gold=2')]], 'zoo-again': [pet, [pref('crazyaudrey', 'played', 1)]], 'baskets': [then(pet, go(AUDREY + 'baskets'))], 'village-game': [game, [dice(4)]],
    'song-gives': [song, [dice(44)]], 'song-takes': [song, [dice(1)]], 'song-nothing': [song, [dice(9)]], 'song-none': [go(SETH), [pref('sethsong', 'been', 1)]], 'song-asks': [go(SETH)],
    'inn-menu': [go('inn.php')], 'village-map': [go('village.php')],
  };
  for (const name of Object.keys(cases)) if (!new RegExp(process.env.RZ_EVENTS_ONLY || '').test(name)) delete cases[name];
  const whole = !process.env.RZ_EVENTS_ONLY;
  // Each page is reached once and looked at in twelve sizes.
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(me, ...calm, ...queries);
    await me.setViewportSize({ width: 1280, height: 650 });
    await reach(me);
    const found = [];
    for (const [width, height] of SIZES) {
      await me.setViewportSize({ width, height });
      found.push(...(await wrong(me, width)).map((what) => `${width}: ${what}`));
      if (/^(inn-menu|village-map)$/.test(name)) {
        // The menu's press looks as its links do: as wide as they are, in their places, in their type and colors.
        found.push(...(await me.evaluate((width) => {
          const row = document.querySelector('.rz-navpress button'), kind = row.classList.contains('rz-place') ? 'a.rz-place' : 'nav a.rz-navitem';
          const links = [...document.querySelectorAll(kind)].filter((e) => e.checkVisibility());
          if (!row.checkVisibility() || links.length === 0) return [];
          const [mine, other] = [row.getBoundingClientRect(), links[0].getBoundingClientRect()], found = [];
          if (Math.abs(mine.width - other.width) > 1) found.push(`${width}: the press is ${mine.width} wide, a link ${other.width}`);
          if (!links.some((e) => Math.abs(e.getBoundingClientRect().left - mine.left) < 1 || Math.abs(e.getBoundingClientRect().top - mine.top) < 1)) found.push(`${width}: the press stands in no link's place`);
          const [a, b] = [row, links[0]].map((e) => getComputedStyle(e));
          for (const name of ['fontFamily', 'fontSize', 'fontWeight', 'color', 'backgroundColor', 'borderTopWidth', 'borderTopColor', 'borderRadius', 'minHeight', 'textDecorationLine', ...(kind === 'a.rz-place' ? [] : ['lineHeight', 'paddingTop', 'paddingLeft'])])
            if (a[name] !== b[name]) found.push(`${width}: ${name} ${a[name]}, a link's ${b[name]}`);
          return found;
        }, width)));
      }
      await picture(me, `${name}-${width}`);
    }
    // At 320 the map breaks the longest of the game's names, as its style says (maintenance task 56).
    check(`${name}: nothing sideways, cut, broken, small or faint at twelve sizes`, found.filter((what) => what !== '320: broken Haberdashery'), []);
  }

  // The first screens: what must be whole over the tabs (390 x 844, which begin at 791) and in the window (1280 x 650).
  const box = async (page, selector) => { const r = await page.locator(selector).first().boundingBox(); return r && [Math.round(r.y), Math.round(r.y + r.height)]; };
  const choices = ['.rz-cavebar > :nth-child(1)', '.rz-cavebar > :nth-child(2)'];
  const answered = ['.rz-answer', '.rz-next-main'];
  const phone = {
    ...Object.fromEntries(['fairy', 'fairy-nogem', 'foilwench', 'stream', 'mine', 'mine-nofights', 'audrey', 'road-stream', 'inside-private', 'inside-public', 'baskets'].map((name) => [name, choices])),
    ...Object.fromEntries(['gold', 'gem', 'fairy-gift', 'fairy-dust', 'stream-invigorated', 'stream-perceptive', 'stream-energetic', 'stream-healthy', 'mine-skull', 'mine-gold', 'mine-gems', 'mine-lode', 'audrey-two',
      'audrey-three', 'audrey-hedgehogs', 'audrey-none'].map((name) => [name, answered])),
    'doors': ['.rz-ware >> nth=0', '.rz-ware >> nth=1'], 'doors-short': ['.rz-ware >> nth=0', '.rz-ware >> nth=1'],
  };
  const desk = Object.fromEntries(['gold', 'gem', 'stream-invigorated', 'stream-perceptive', 'stream-energetic', 'stream-healthy'].map((name) => [name, answered]));
  for (const [[width, height], screens] of [[[390, 844], phone], [[1280, 650], desk]]) {
    for (const [name, must] of Object.entries(screens)) {
      if (!cases[name]) continue;
      const [reach, queries = []] = cases[name];
      await set(me, ...calm, ...queries);
      await me.setViewportSize({ width, height });
      await reach(me);
      const edge = width === 390 ? await me.evaluate(() => { const t = document.querySelector('.rz-tabbar'); return t && t.checkVisibility() ? Math.round(t.getBoundingClientRect().top) : innerHeight; }) : height;
      const rects = [];
      for (const selector of must) rects.push(await box(me, selector));
      const over = must.filter((s, n) => !rects[n] || rects[n][1] > edge);
      check(`${name} at ${width} x ${height}: ${must.map((s, n) => `${s} ${rects[n]}`).join('; ')} (over ${edge})`, over, []);
      if (pictures) await me.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // The menu's press: by its key, on a phone's Go tab, and twice before the answer comes, which sends it once.
  if (whole) {
  await set(me, ...calm, dice(44));
  await me.setViewportSize({ width: 1280, height: 650 });
  await me.goto(base + 'inn.php');
  await Promise.all([me.waitForNavigation(), me.keyboard.press('l')]);
  check('L in the inn: he sings', (await me.locator('.rz-answer h2').textContent()).trim(), 'It Lifts Your Spirits');
  await set(me, ...calm, dice(44));
  await me.setViewportSize({ width: 390, height: 844 });
  await me.goto(base + 'inn.php');
  const tab = me.locator('.rz-tab', { hasText: 'Go' });
  await tab.click();
  const row = await me.locator('.rz-navpress button').boundingBox();
  check('the press on a phone\'s Go tab: in the window and 44px high', row !== null && row.y >= 0 && row.y + row.height <= 844 && row.height >= 44, true);
  if (pictures) await me.screenshot({ path: `${pictures}/first-inn-go-390.png` });
  let sent = 0;
  me.on('request', (request) => { if (request.method() === 'POST') sent += 1; });
  await Promise.all([me.waitForNavigation(), me.locator('.rz-navpress button').dblclick()]);
  check('pressed twice, sent once', [sent, (await me.locator('h1').textContent()).trim()], [1, 'Seth the Bard']);
  await set(me, ...calm);
  await me.goto(base + 'village.php');
  await press('.rz-navpress button')(me);
  check('the tile on a phone\'s map', (await me.locator('h1').textContent()).trim(), "Crazy Audrey's Zoo");
  await set(me, ...calm, waits('goldmine'), dice(2));
  await me.setViewportSize({ width: 1280, height: 650 });
  await me.goto(base + 'forest.php');
  await Promise.all([me.waitForNavigation(), me.keyboard.press('m')]);
  check('M in the mine', (await me.locator('.rz-answer h2').textContent()).trim(), 'You Find Gold!');
  }

  // Without scripts: the same pages, and the presses go through.
  const bare = await open({ javaScriptEnabled: false });
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    const found = [];
    // Pressed at each width, so that a press works at each.
    for (const width of [390, 1280]) {
      await set(bare, ...calm, ...queries);
      await bare.setViewportSize({ width, height: 844 });
      await reach(bare);
      found.push(...(await wrong(bare, width)).map((what) => `${width}: ${what}`));
      await picture(bare, `no-scripts-${name}-${width}`);
    }
    check(`${name}, no scripts: reached by its presses, nothing sideways, cut, broken, small or faint at 390 and 1280`, found, []);
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
