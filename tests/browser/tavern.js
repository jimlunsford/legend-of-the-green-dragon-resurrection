// Maintenance task 65: the Dark Horse Tavern and its games in Chromium. Run by tavern.py, which installs the game, makes the
// players and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may
// skip in CI").  node tavern.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_TAVERN_PICTURES;
const ROWAN = 4;
const LOGIN = ['CrawlRowan', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [690, 900], [768, 1024], [900, 800], [901, 800], [975, 800], [1024, 768], [1152, 800], [1280, 650], [1440, 900], [844, 390]];
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const visit = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    // A used form is answered with status 409 and a bet that cannot be taken with 400, as the game answers them.
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of (409|400)/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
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
    // The box of a post's three dots reaches into the card's padding, so that the dots end where the words do; nothing else of it may stand out.
    for (const dots of document.querySelectorAll('.rz-post-more')) dots.style.marginRight = '0';
    if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
    const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
    const main = document.querySelector('.rz-main');
    for (const e of main.querySelectorAll('*')) {
      // A box holding a long value scrolls inside itself, as every text box does.
      if (shown(e) && !e.closest('select, svg, input') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline' && getComputedStyle(e).textOverflow !== 'ellipsis') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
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
  const moduleset = (module, name, value) => ['REPLACE INTO module_settings (modulename,setting,value) VALUES (?,?,?)', [module, name, String(value)]];
  const pref = (module, name, value) => ['REPLACE INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,4,?)', [module, name, String(value)]];
  const calm = [
    state("name='Yeoman Rowan',title='Yeoman',race='Human',specialty='MP',sex=0,level=8,dragonkills=0,dragonpoints='a:0:{}',alive=1,hitpoints=73,maxhitpoints=96,attack=16,defense=16,"
      + "weapon='Broadsword',weapondmg=8,armor='Chain Mail',armordef=8,gold=1457,goldinbank=0,gems=6,experience=5075,turns=60,spirits=0,charm=10,hashorse=0,badguy='',bufflist='a:0:{}',"
      + "companions='a:0:{}',specialinc='module:darkhorse',specialmisc='',location='Degolburg'"),
    ["DELETE FROM module_userprefs WHERE userid=4 AND modulename='game_fivesix'", []],
    ["DELETE FROM module_userprefs WHERE userid=4 AND modulename='cities' AND setting IN ('paidcost','destination','traveltoday')", []],
    setting('crawl_seed', 1), setting('crawl_met', ''), setting('crawl_host', ''),
    moduleset('game_fivesix', 'jackpot', 1240), moduleset('game_fivesix', 'cost', 5),
    ["UPDATE modules SET active=0 WHERE modulename='cities'", []],
    ["UPDATE modules SET active=1 WHERE modulename IN ('game_dice','game_stones','game_fivesix')", []],
  ];
  // A stored wager, as the games store it, with a bet on the table or ended.
  const wager = (game, data, gold, extra = {}) => state('specialmisc=?', [JSON.stringify({ version: 1, id: 'a'.repeat(32), owner: ROWAN, game, wager: gold, stage: 'play', active: true, result: 'pending', settled: false, data: JSON.stringify(data), ...extra })]);
  const dice = (roll, tries = 1) => wager('game_dice', { roll, tries, opponent: 0 }, 200);
  const stones = (red, blue, player, oldman, side) => wager('game_stones', { red, blue, player, oldman, side, bet: 200 }, 200);
  const seed = (number) => setting('crawl_seed', number);
  const forest = go('forest.php');
  const button = (address) => press(`form[action="${address}"] button`);
  const link = (address) => press(`a[href="${address}"]`);
  const room = then(forest, link('forest.php?op=tavern'));
  const oldman = then(room, link('forest.php?op=oldman'));
  const game = (name) => then(oldman, press(`a[href*="module=game_${name}&"]`));
  // A game with a bet on the table already is opened by its own address (the old man would ask about it first).
  const held = (name) => then(room, go(`runmodule.php?module=game_${name}`));
  const DICE = 'runmodule.php?module=game_dice';
  const STONES = 'runmodule.php?module=game_stones';
  const SIXES = 'runmodule.php?module=game_fivesix';
  const bet = (name, typed, ...rest) => then(game(name), async (page) => { if (typed !== null) await page.fill('#rz-bet', typed); }, ...rest);
  const diceRoll = (typed) => bet('dice', typed, press(`form[action="${DICE}"] button[value="bet"]`));
  const stonesSide = (typed, side = 'likepair') => bet('stones', typed, press(`form[action="${STONES}"] button[value="${side}"]`));
  const stonesDraw = then(held('stones'), press(`form[action="${STONES}"] button[name="action"]`));
  const bartender = then(room, link('forest.php?op=bartender'));
  const search = (name) => then(bartender, async (page) => { await page.fill('#name', name); }, press('.rz-enemy-find button'));
  const ask = (name, login) => then(search(name), press(`form[action="forest.php?op=bartender&what=enemies&who=${login}"] button`));
  const ROAD = 'runmodule.php?module=cities&';
  // A village's address shows the travel page since maintenance task 66: that village's row sets out.
  const trip = then(go(ROAD + 'op=travel&city=Qexelcrag'), press(`form[action^="${ROAD}op=travel&city=Qexelcrag&"] button`));
  const road = [setting('crawl_met', 'darkhorse'), ["UPDATE modules SET active=1 WHERE modulename='cities'", []], state("specialinc=''")];
  // Every page: how it is reached, and what it needs first.
  const cases = {
    'outside': [forest], 'room': [room], 'room-bet': [room, [dice(4)]], 'tables': [then(room, link('forest.php?op=tables'))],
    'left': [then(room, press('.rz-wayout-press button'))], 'not-gone-in': [then(forest, button('forest.php?op=leaveleave'))],
    'left-bet': [then(room, press('.rz-main > a.rz-wayout')), [dice(4)]],
    'road-outside': [trip, road], 'road-room': [then(trip, link('runmodule.php?module=cities&op=tavern')), road],
    'road-left': [then(trip, link('runmodule.php?module=cities&op=tavern'), press('.rz-wayout-press button')), road],
    'ride': [go('forest.php'), [state("specialinc=''"), state('hashorse=(SELECT value FROM settings WHERE setting=?)', ['crawl_mount'])]],
    'ride-question': [go('runmodule.php?module=darkhorse&op=enter'), [state("specialinc=''"), state('hashorse=(SELECT value FROM settings WHERE setting=?)', ['crawl_mount'])]],
    'old-man': [oldman], 'old-man-bet': [oldman, [dice(4)]], 'old-man-host': [oldman, [setting('crawl_host', '1')]], 'old-man-no-games': [oldman, [["UPDATE modules SET active=0 WHERE modulename LIKE 'game%'", []]]],
    'dice': [game('dice')], 'dice-play': [held('dice'), [dice(4)]], 'dice-third': [held('dice'), [dice(5, 3)]], 'dice-bet': [diceRoll('200'), [seed(3)]],
    'dice-win': [then(held('dice'), press('button[value="keep"]')), [dice(6, 1), seed(9)]], 'dice-loss': [then(held('dice'), press('button[value="keep"]')), [dice(1, 2), seed(2)]],
    'dice-tie': [then(held('dice'), press('button[value="keep"]')), [dice(6, 3), seed(2)]], 'dice-refused': [diceRoll('')], 'dice-purse': [diceRoll('5000')], 'dice-broke': [game('dice'), [state('gold=0')]],
    'stones': [game('stones')], 'stones-bet': [stonesSide('200'), [seed(1)]], 'stones-play': [stonesDraw, [stones(5, 5, 4, 2, 'likepair'), seed(3)]], 'stones-again': [held('stones'), [stones(5, 5, 4, 2, 'likepair')]],
    'stones-win': [stonesDraw, [stones(1, 1, 8, 6, 'unlikepair')]], 'stones-loss': [stonesDraw, [stones(1, 1, 6, 8, 'likepair')]], 'stones-tie': [stonesDraw, [stones(1, 1, 8, 6, 'likepair')]],
    'stones-see': [held('stones'), [stones(0, 0, 10, 6, 'likepair')]], 'stones-refused': [stonesSide('')], 'stones-purse': [stonesSide('5000', 'unlikepair')], 'stones-broke': [game('stones'), [state('gold=0')]],
    'sixes': [game('fivesix')], 'sixes-short': [game('fivesix'), [state('gold=2')]], 'sixes-used': [game('fivesix'), [pref('game_fivesix', 'playstoday', 10)]],
    'sixes-rolled': [then(game('fivesix'), press(`form[action="${SIXES}"] button`)), [seed(3)]],
    'sixes-win': [then(game('fivesix'), press(`form[action="${SIXES}"] button`)), [seed(1174), moduleset('game_fivesix', 'jackpot', 4999)]],
    'barman': [bartender], 'barman-found': [search('bran')], 'barman-many': [search('')], 'barman-self': [search('Rowan')], 'barman-nobody': [search('xyzzy')],
    'barman-told': [ask('Corwin', 'CrawlCorwin')], 'barman-broke': [ask('Corwin', 'CrawlCorwin'), [state('gold=20')]], 'barman-accent': [search('Zoé')],
    'colors': [then(room, link('forest.php?op=bartender&what=colors'))], 'colors-typed': [then(room, link('forest.php?op=bartender&what=colors'), async (page) => { await page.fill('#input', '`1Blue `QOrange `)Black `'); await Promise.all([page.waitForNavigation(), page.press('#input', 'Enter')]); })],
  };
  for (const name of Object.keys(cases)) if (!new RegExp(process.env.RZ_TAVERN_ONLY || '').test(name)) delete cases[name];
  const whole = !process.env.RZ_TAVERN_ONLY;
  // Each page is reached once and looked at in fourteen sizes.
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(me, ...calm, ...queries);
    await me.setViewportSize({ width: 1280, height: 650 });
    await reach(me).catch((error) => { throw new Error(`${name}: ${error.message}`); });
    const found = [];
    for (const [width, height] of SIZES) {
      await me.setViewportSize({ width, height });
      found.push(...(await wrong(me, width)).map((what) => `${width}: ${what}`));
      // The way out that is a press looks and stands as a link there does.
      if (/^(room|road-room)$/.test(name)) {
        const press = await me.locator('.rz-wayout-press button').boundingBox();
        const title = await me.locator('h1').boundingBox();
        const main = await me.locator('.rz-main').boundingBox();
        if (width <= 900 && (press === null || press.x < title.x + title.width || press.x + press.width > main.x + main.width + 1 || Math.abs(press.y + press.height / 2 - title.y - title.height / 2) > 24)) {
          found.push(`${width}: the way out stands at ${JSON.stringify(press)}, the title ${JSON.stringify(title)}`);
        }
      }
      await picture(me, `${name}-${width}x${height}`);
    }
    check(`${name}: nothing sideways, cut, broken, small or faint at fourteen sizes`, found, []);
  }

  // The first screens: what must be whole over the tabs (390 x 844, which begin at 791) and in the window (1280 x 650).
  const box = async (page, selector) => { const r = await page.locator(selector).first().boundingBox(); return r && [Math.round(r.y), Math.round(r.y + r.height)]; };
  const doors = ['.rz-tavern-doors li >> nth=0', '.rz-tavern-doors li >> nth=1', '.rz-tavern-doors li >> nth=2', '.rz-tavern-doors li >> nth=3'];
  const games = ['.rz-tavern-games .rz-ware >> nth=0', '.rz-tavern-games .rz-ware >> nth=1'];
  const playing = ['.rz-seat >> nth=0', '.rz-seat >> nth=1', '.rz-stake', '.rz-cavebar button >> nth=0', '.rz-cavebar button >> nth=1'];
  const ended = ['.rz-seat >> nth=0', '.rz-seat >> nth=1', '.rz-answer'];
  const screens = {
    'room': doors, 'old-man': games, 'dice-play': playing, 'dice-win': ended, 'dice-loss': ended, 'dice-tie': ended,
    'stones': ['.rz-bet-row input', '.rz-cavebar button >> nth=0', '.rz-cavebar button >> nth=1'], 'stones-refused': ['.rz-bet-row input', '.rz-bet-why', '.rz-cavebar button >> nth=0', '.rz-cavebar button >> nth=1'],
    'stones-purse': ['.rz-bet-row input', '.rz-bet-why', '.rz-cavebar button >> nth=0', '.rz-cavebar button >> nth=1'],
    'stones-play': ['.rz-stones', '.rz-facts-three', '.rz-cavebar button'], 'sixes-rolled': ['.rz-fivedice', '.rz-answer h2'],
    'barman-told': ['.rz-enemy', '.rz-facts > div >> nth=0', '.rz-facts > div >> nth=5'],
  };
  for (const [width, height] of [[390, 844], [1280, 650]]) {
    for (const [name, list] of Object.entries(screens)) {
      if (!cases[name]) continue;
      const must = name === 'room' && width === 1280 ? list.slice(0, 3) : list;
      const [reach, queries = []] = cases[name];
      await set(me, ...calm, ...queries);
      await me.setViewportSize({ width, height });
      await reach(me);
      const edge = width === 390 ? await me.evaluate(() => { const t = document.querySelector('.rz-tabbar'); return t && t.checkVisibility() ? Math.round(t.getBoundingClientRect().top) : innerHeight; }) : height;
      const rects = [];
      for (const selector of must) rects.push(await box(me, selector));
      const over = must.filter((s, n) => !rects[n] || rects[n][1] > edge);
      check(`${name} at ${width} x ${height}: ${must.map((s, n) => `${s} ${rects[n]}`).join('; ')} (over ${edge})`, over, []);
      // The box for a bet on the stones is over its two buttons, not behind them (maintenance task 89b).
      if (['stones', 'stones-refused', 'stones-purse'].includes(name)) check(`${name} at ${width} x ${height}: the box ends over its buttons`, rects[0][1] <= rects.at(-2)[0] && rects[0][1] <= rects.at(-1)[0], true);
      if (pictures) await me.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // The keys, and a press twice before the answer comes, which sends it once.
  if (whole) {
    await set(me, ...calm);
    await me.setViewportSize({ width: 1280, height: 650 });
    await room(me);
    await Promise.all([me.waitForNavigation(), me.keyboard.press('p')]);
    check('P in the room: the old man', (await me.locator('h1').textContent()).trim(), 'The Old Man');
    await set(me, ...calm);
    await room(me);
    const exit = (await me.locator('.rz-wayout-press button').getAttribute('data-rz-key')).toLowerCase();
    await Promise.all([me.waitForNavigation(), me.keyboard.press(exit)]);
    check(`${exit} in the room: left`, (await me.locator('.rz-answer h2').textContent()).trim(), 'The Mist Clears');
    await set(me, ...calm, dice(4));
    await held('dice')(me);
    await Promise.all([me.waitForNavigation(), me.keyboard.press('k')]);
    check('K at the dice: kept', await me.locator('.rz-answer').count(), 1);
    await set(me, ...calm);
    await game('dice')(me);
    let sent = 0;
    me.on('request', (request) => { if (request.method() === 'POST') sent += 1; });
    await me.fill('#rz-bet', '10');
    await Promise.all([me.waitForNavigation(), me.locator('button[value="bet"]').dblclick()]);
    check('Roll pressed twice, sent once', [sent, await me.locator('.rz-stake').count()], [1, 1]);
    // Enter in the stones' box picks no side and sends nothing.
    await set(me, ...calm);
    await game('stones')(me);
    sent = 0;
    await me.fill('#rz-bet', '10');
    await me.press('#rz-bet', 'Enter');
    await me.waitForTimeout(500);
    check('Enter in the stones\' box sends nothing', sent, 0);
  }

  // Without scripts: the same pages, and the presses go through.
  const bare = await open({ javaScriptEnabled: false });
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    const found = [];
    // Pressed at each width, so that a press works at each.
    for (const width of [390, 1280]) {
      await set(bare, ...calm, ...queries);
      await bare.setViewportSize({ width, height: 844 });
      await reach(bare).catch((error) => { throw new Error(`${name}, no scripts, ${width}: ${error.message}`); });
      found.push(...(await wrong(bare, width)).map((what) => `${width}: ${what}`));
      await picture(bare, `no-scripts-${name}-${width}`);
    }
    check(`${name}, no scripts: reached by its presses, nothing sideways, cut, broken, small or faint at 390 and 1280`, found, []);
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
