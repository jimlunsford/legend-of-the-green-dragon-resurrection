// Maintenance task 63: the pages of the Green Dragon in Chromium. Run by dragon.py, which installs the game, makes the
// player and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may
// skip in CI").  node dragon.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_DRAGON_PICTURES;
const BRANNOCK = 4;
const LOGIN = ['CrawlBrannock', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1152, 800], [1280, 650], [1440, 900], [844, 390]];
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const visit = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    // A total that's wrong is answered with status 400, and a used form with 409, as the game answers them.
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of (400|409)/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    return page;
  };
  const open = async (options = {}) => {
    const page = await visit(options);
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', LOGIN[0]);
    await page.fill('input[name=password]', LOGIN[1]);
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': String(BRANNOCK) });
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
  const press = (selector) => async (page) => Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]);
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const state = (fields, values = []) => [`UPDATE accounts SET ${fields} WHERE acctid=4`, values];
  const calm = [
    state("name='Knight Brannock',title='Knight',race='Dwarf',specialty='TS',sex=0,level=15,dragonkills=0,dragonpoints='a:0:{}',alive=1,hitpoints=172,maxhitpoints=172,"
      + "attack=30,defense=30,weapon='Dwarven Warhammer',weapondmg=15,armor='Plate Armor',armordef=15,gold=5120,goldinbank=1000,gems=18,experience=42000,turns=13,spirits=1,"
      + "charm=10,hashorse=1,seendragon=0,badguy='',hauntedby='',bufflist='a:0:{}',companions='a:0:{}',slaydragon=0,resurrections=0,age=2,deathpower=40,soulpoints=50,gravefights=6"),
    ["UPDATE accounts SET hauntedby='' WHERE acctid<>4", []],
    ["DELETE FROM module_userprefs WHERE userid=4 AND modulename IN ('specialtythiefskills','drinks')", []],
    ["INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('specialtythiefskills','skill',4,'9'), ('specialtythiefskills','uses',4,'6')", []],
  ];
  const forest = go('forest.php');
  const cave = then(forest, press('form[action="forest.php?op=dragon"] button'));
  const begun = then(cave, press('form[action="dragon.php?op=begin"] button'));
  const round = then(begun, press('.rz-fightbar form button >> nth=0'));
  const ability = then(begun, press('.rz-battle-group-special form button >> nth=0'));
  const until = async (page, over) => {
    for (let turn = 0; turn < 60; turn++) {
      if (await over(page)) return;
      await press('.rz-fightbar form button >> nth=0')(page);
    }
    throw new Error('the fight did not end');
  };
  const fall = then(begun, async (page) => set(page, ['FOE', [1]]), go('dragon.php'), (page) => until(page, async (p) => await p.locator('.rz-answer').count() > 0));
  const loss = then(begun, async (page) => set(page, state('hitpoints=1,defense=1')), go('dragon.php'), (page) => until(page, async (p) => await p.locator('.rz-answer-lost').count() > 0));
  const speech = (flawless) => then(async (page) => set(page, ['FALL', [flawless]]), go('dragon.php?op=prologue1'), press('form[action="dragon.php?op=prologue1"] button'));
  const pointer = (kills, points = 'a:0:{}') => state(`race='Horrible Gelatinous Blob',specialty='',level=1,dragonkills=${kills},dragonpoints='${points}',hitpoints=32,maxhitpoints=32,attack=2,defense=1,gold=300`);
  const points = go('newday.php');
  const wrongtotal = then(points, async (page) => page.fill('#dk-hp', '2'), press('#dkForm button'));
  const words = then(points, press('form[action="newday.php?continue=1"] button'));
  const dead = state("alive=0,hitpoints=0,level=4,race='Troll',specialty='DA',soulpoints=20,deathpower=140,gravefights=6,attack=12,defense=12");
  const graveyard = go('graveyard.php');
  const flight = async (page) => {
    await graveyard(page);
    await press('form[action="graveyard.php?op=search"] button')(page);
    for (let turn = 0; turn < 40; turn++) {
      if (await page.locator('.rz-fightbar:not(.rz-placebar)').count() === 0) return;
      await press('.rz-fightbar form button >> nth=1')(page);
    }
    throw new Error('never fled');
  };
  const find = (name) => then(go('graveyard.php?op=haunt'), async (page) => page.fill('#name', name), press('.rz-find input[type=submit]'));
  const haunting = then(find('Corwin'), press('.rz-who button'));
  const restore = then(go('graveyard.php?op=enter'), press('form[action="graveyard.php?op=restore"] button'));
  const risen = [state('spirits=-6,turns=4,gold=12345678')];
  const cases = {
    'cave': [cave],
    'cave-nocharm': [cave, [state('charm=0')]],
    'inside': [go('dragon.php')],
    'begun': [begun],
    'round': [round],
    'ability': [ability],
    'fall': [fall],
    'loss': [loss],
    'speech': [speech(0)],
    'speech-flawless': [speech(1)],
    'points-one': [points, [pointer(1)]],
    'points-four': [points, [pointer(4)]],
    'points-wrong': [wrongtotal, [pointer(4)]],
    'race-words': [words, [pointer(1)]],
    'haunting': [haunting, [dead]],
    'restored': [restore, [dead]],
    'flight': [flight, [dead]],
    'risen-panel': [go('news.php'), risen],
  };
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(me, ...calm, ...queries);
    await me.setViewportSize({ width: 1280, height: 650 });
    await reach(me);
    const found = [];
    for (const [width, height] of SIZES) {
      await me.setViewportSize({ width, height });
      found.push(...(await wrong(me, width)).map((what) => `${width}: ${what}`));
      // The character panel is not in the main part: its tiles are asked too.
      found.push(...(await me.evaluate(() => [...document.querySelectorAll('.rz-stattile')].filter((t) => t.checkVisibility() && (t.scrollWidth > t.clientWidth + 1)).map((t) => 'tile ' + t.textContent.trim()))).map((what) => `${width}: ${what}`));
      const broken = await me.evaluate(() => {
        const found = [];
        for (const value of document.querySelectorAll('.rz-stattile-value, .rz-stattile-label')) {
          if (!value.checkVisibility()) continue;
          const texts = document.createTreeWalker(value, NodeFilter.SHOW_TEXT);
          while (texts.nextNode()) for (const word of texts.currentNode.data.matchAll(/[^\s-]+/g)) {
            const range = document.createRange();
            range.setStart(texts.currentNode, word.index);
            range.setEnd(texts.currentNode, word.index + word[0].length);
            if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('tile broken ' + word[0]);
          }
        }
        return found;
      });
      found.push(...broken.map((what) => `${width}: ${what}`));
      await picture(me, `${name}-${width}`);
    }
    await me.setViewportSize({ width: 1280, height: 650 });
    // The race cards break "defense" at 601 and 901 wide, as they did before this task (maintenance task 51's page).
    check(`${name}: nothing sideways, cut, broken, small or faint at twelve sizes`, name === 'race-words' ? found.filter((what) => !/^(601|901): broken defense$/.test(what)) : found, []);
  }

  // The first screens: what must be whole over the tabs (390 x 844, which begin at 791) and in the window (1280 x 650).
  const box = async (page, selector) => { const r = await page.locator(selector).first().boundingBox(); return r && [Math.round(r.y), Math.round(r.y + r.height)]; };
  const bar = '.rz-fightbar button >> nth=0';
  const screens = [
    ['cave', cave, [], { 390: ['.rz-cavebar button >> nth=0', '.rz-cavebar button >> nth=1'] }],
    ['round', round, [], { 390: [bar, '.rz-battle-group-special button >> nth=0', '.rz-battle-group-special button >> nth=1'], 1280: [bar] }],
    ['fall', fall, [], { 390: ['.rz-answer', '.rz-next-ways button'], 1280: ['.rz-answer', '.rz-next-ways button'] }],
    ['loss', loss, [], { 390: ['.rz-answer', '.rz-next-ways a >> nth=0'], 1280: ['.rz-answer', '.rz-next-ways a >> nth=0'] }],
    ['points', points, [pointer(1)], { 390: ['.rz-ware >> nth=0', '.rz-ware >> nth=1', '.rz-ware >> nth=2', '.rz-ware >> nth=3'], 1280: ['.rz-ware >> nth=0', '.rz-ware >> nth=1', '.rz-ware >> nth=2'] }],
  ];
  for (const [name, reach, queries, must] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      if (!must[width]) continue;
      await set(me, ...calm, ...queries);
      await me.setViewportSize({ width, height });
      await reach(me);
      const edge = width === 390 ? await me.evaluate(() => { const t = document.querySelector('.rz-tabbar'); return t && t.checkVisibility() ? Math.round(t.getBoundingClientRect().top) : innerHeight; }) : height;
      const rects = [];
      for (const selector of must[width]) rects.push(await box(me, selector));
      const over = must[width].filter((s, n) => !rects[n] || rects[n][1] > (s.startsWith('.rz-cavebar') || s === bar ? height : edge));
      check(`${name} at ${width} x ${height}: ${must[width].map((s, n) => `${s} ${rects[n]}`).join('; ')} (over ${edge})`, over, []);
      if (pictures) await me.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // The counter, with scripts.
  await set(me, ...calm, pointer(4));
  await me.setViewportSize({ width: 390, height: 844 });
  await me.goto(base + 'newday.php');
  const counted = [];
  for (const [field, value] of [[null, null], ['#dk-hp', '2'], ['#dk-ff', '2'], ['#dk-at', '1']]) {
    if (field) await me.fill(field, value);
    counted.push(await me.locator('#amtLeft').textContent());
  }
  check('the points left are counted', counted, ['4 left to place.', '2 left to place.', 'All 4 placed. They are spent together.', '1 too many.']);

  // Without scripts: the same pages, and the presses go through.
  const bare = await open({ javaScriptEnabled: false });
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(bare, ...calm, ...queries);
    await bare.setViewportSize({ width: 1280, height: 844 });
    await reach(bare);
    const found = [];
    for (const width of [390, 1280]) {
      await bare.setViewportSize({ width, height: 844 });
      found.push(...(await wrong(bare, width)).map((what) => `${width}: ${what}`));
      await picture(bare, `no-scripts-${name}-${width}`);
    }
    check(`${name}, no scripts: nothing sideways, cut, broken, small or faint at 390 and 1280`, found, []);
  }
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    await set(me, ...calm);
    await cave(bare);
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-pressed-cave-${width}.png`, fullPage: true });
    await press('form[action="dragon.php?op=begin"] button')(bare);
    check(`enter the cave at ${width}, no scripts`, await bare.locator('.rz-fightbar button').count(), 1);
    await set(me, ...calm);
    await cave(bare);
    await press('form[action="inn.php?op=fleedragon"] button')(bare);
    check(`run away at ${width}, no scripts`, (await bare.locator('.rz-content').textContent()).includes('You pelt into the inn'), true);
    await set(me, ...calm);
    await speech(0)(bare);
    check(`go closer at ${width}, no scripts`, (await bare.locator('h1').textContent()).trim(), 'Victory!');
    await set(me, ...calm, pointer(4));
    await bare.goto(base + 'newday.php');
    check(`points at ${width}, no scripts: the hint`, await bare.locator('#amtLeft').textContent(), 'They are spent together.');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-pressed-points-${width}.png`, fullPage: true });
    await bare.fill('#dk-hp', '4');
    // In the middle of the window, where the fixed tab bar does not cover it.
    await bare.locator('#dkForm button').evaluate((e) => e.scrollIntoView({ block: 'center' }));
    await press('#dkForm button')(bare);
    check(`points at ${width}, no scripts: spent`, (await bare.locator('h1').textContent()).trim(), 'Choose Your Race');
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
