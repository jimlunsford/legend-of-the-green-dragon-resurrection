// Maintenance task 87: the lodge inside, a name to write, a purchase and the paid room in Chromium. Run by lodge_shop.py, which installs the game,
// makes the players and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test
// may skip in CI").  node lodge-shop.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_LODGE_PICTURES;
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
    // A refused press and a wrong amount answer with 400 or 409, which the browser notes; nothing else may be said.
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
    await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': String(ROWAN) });
    return page;
  };
  const set = async (page, ...queries) => {
    const answer = await (await page.request.post(base + 'crawl-set.php', { data: queries })).text();
    if (answer !== 'ok') throw new Error(answer);
  };
  const pref = (module, name, value) => ['INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,4,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, name, String(value)]];
  // The player as the drawings have them: level 8, 1,457 gold, a Broadsword, Chain Mail and a Pony, 75 points, nothing named.
  const named = (name, value) => pref('lodgebook', name, value);
  const calm = [
    ["UPDATE accounts SET gold=1457,goldinbank=3000,gems=6,turns=60,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,weapon='Broadsword',weapondmg=8,weaponvalue=2400,armor='Chain Mail',armordef=8,armorvalue=2400,hashorse=1,donation=75,donationspent=0,superuser=0,boughtroomtoday=0,dragonkills=0,location='Degolburg',specialinc='',badguy='',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=4", []],
    ["DELETE FROM module_userprefs WHERE modulename='lodgebook'", []],
  ];
  const account = (set) => ['UPDATE accounts SET ' + set + ' WHERE acctid=4', []];
  // Thirty wide letters, one word: the longest a name gets.
  const WIDE = 'W'.repeat(30);
  const all = (name) => [named('weaponname', name), named('weaponshop', 'Broadsword'), named('armorname', name), named('armorshop', 'Chain Mail'), named('mountname', name), named('namedat', '2026-12-26 12:00:00'),
    ['UPDATE accounts SET weapon=?,armor=? WHERE acctid=4', [name, name]]];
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
      // A long name scrolls inside the box it is typed in, as any text box's words do.
      if (shown(e) && !e.closest('select, svg, input') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
    }
    if (width <= 600) for (const e of main.querySelectorAll('a, button, summary, input:not([type=hidden]), select')) {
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
      // Thirty wide letters in one word wrap where they must.
      if (!shown(texts.currentNode.parentElement) || /W{30}/.test(word[0])) continue;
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
  const typed = (name) => async (page) => page.fill('#rz-name', name);
  const BOOK = 'runmodule.php?module=lodgebook';
  const naming = (thing) => then(go('lodge.php'), press(`.rz-lodge-wares a[href$="thing=${thing}"]`));
  const show = press('button[form=rz-nameform]');
  const shown = (thing, name) => then(naming(thing), typed(name), show);
  const buy = press('.rz-lodgebar .rz-button-primary');
  const cases = {
    'lodge': [go('lodge.php')],
    'lodge-poor': [go('lodge.php'), [account('donation=100,donationspent=90')]],
    'lodge-bare': [go('lodge.php'), [account("weapon='Fists',weapondmg=0,weaponvalue=0,armor='T-Shirt',armordef=0,armorvalue=0,hashorse=0")]],
    'lodge-named': [go('lodge.php'), [...all('Biscuit'), named('nights', 7)]],
    'lodge-wide': [go('lodge.php'), all(WIDE)],
    'name-weapon': [naming('weapon')],
    'name-wrong': [shown('weapon', 'Widow*maker')],
    'name-weapon-shown': [shown('weapon', 'Widowmaker')],
    'name-armor-shown': [shown('armor', 'Old Faithful')],
    'name-mount-shown': [shown('mount', 'Biscuit')],
    'name-wide-shown': [shown('weapon', WIDE)],
    'name-mount-wide': [shown('mount', WIDE)],
    'name-again': [shown('weapon', 'Kindness'), [...all('Biscuit')]],
    'named-weapon': [then(shown('weapon', 'Widowmaker'), buy)],
    'named-armor': [then(shown('armor', 'Old Faithful'), buy)],
    'named-mount': [then(shown('mount', 'Biscuit'), buy)],
    'named-wide': [then(shown('weapon', WIDE), buy)],
    'nights-bought': [then(go('lodge.php'), press('.rz-lodge-wares form button'))],
    'room-paid': [go('inn.php?op=room'), [named('nights', 10)]],
    'room-paid-last': [go('inn.php?op=room'), [named('nights', 1), account('gold=10,goldinbank=0')]],
    'points': [go('lodge.php?op=points')],
    'door': [go('lodge.php'), [account('donation=0')]],
    'shop-named': [then(go('weapons.php'), press('.rz-ware button')), [...all('Widowmaker'), account('gold=99999')]],
    'stables-named': [go('stables.php'), all('Biscuit')],
    'staff': [go(BOOK + '&op=names&admin=true'), [...all('Biscuit'), account('superuser=16')]],
    'staff-wide': [go(BOOK + '&op=names&admin=true'), [...all(WIDE), account('superuser=16')]],
    'staff-asks': [then(go(BOOK + '&op=names&admin=true'), press('.rz-lodge-names button')), [...all('Biscuit'), account('superuser=16')]],
  };
  const only = process.env.RZ_LODGE_ONLY ? process.env.RZ_LODGE_ONLY.split(',') : null;
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    if (only && !only.includes(name)) continue;
    await set(rowan, ...calm, ...queries);
    await rowan.setViewportSize({ width: 1280, height: 650 });
    await reach(rowan);
    const found = [];
    for (const [width, height] of SIZES) {
      await rowan.setViewportSize({ width, height });
      found.push(...(await wrong(rowan, width)).map((what) => `${width}: ${what}`));
      await picture(rowan, `${name}-${width}`);
    }
    check(`${name}: nothing sideways, cut, broken, small or faint at twelve sizes`, found, []);
  }

  // The first screens: what has to be whole over the tabs at 390 x 844, and over the fold at 1280 x 650.
  const span = async (locator) => { const r = await locator.boundingBox(); return [Math.round(r.y), Math.round(r.y + r.height)]; };
  const spans = (...selectors) => async (page) => { const found = []; for (const s of selectors) found.push(await span(page.locator(s).first())); return found; };
  const ROWS = ['.rz-lodge-wares li:nth-child(1)', '.rz-lodge-wares li:nth-child(2)', '.rz-lodge-wares li:nth-child(3)'];
  const screens = [
    ['lodge: the points, three rows', go('lodge.php'), spans('.rz-lead', ...ROWS)],
    ['name: the box, how it looks, the gold button', shown('weapon', 'Widowmaker'), spans('#rz-name', '.rz-looks', '.rz-lodgebar .rz-button-primary')],
    ['named: the answer, the points left', then(shown('weapon', 'Widowmaker'), buy), spans('.rz-answer', '.rz-lead')],
    ['nights: the answer, the points left', then(go('lodge.php'), press('.rz-lodge-wares form button')), spans('.rz-answer', '.rz-lead')],
    ['room: a paid night, the purse, the bank', go('inn.php?op=room'), spans('.rz-next-form button', '.rz-lodgebar form:nth-child(1) button', '.rz-lodgebar form:nth-child(2) button'), [named('nights', 10)]],
  ];
  for (const [name, reach, measure, queries = []] of screens) {
    if (only && !only.includes('screens')) continue;
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(rowan, ...calm, ...queries);
      await rowan.setViewportSize({ width, height });
      await reach(rowan);
      await rowan.evaluate(() => scrollTo(0, 0));
      const edge = width === 390 ? await rowan.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
      const parts = await measure(rowan);
      check(`${name} at ${width} x ${height}: ${parts.map((p) => p.join(' to ')).join(', ')}, whole over ${edge}`, parts.every(([, bottom]) => bottom <= edge), true);
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name.split(':')[0]}-${width}.png` });
    }
  }

  if (!only) {
    // Enter in the box shows, and buys nothing; what is typed after "Show Me" is not bought by the gold button.
    await rowan.setViewportSize({ width: 1280, height: 650 });
    await set(rowan, ...calm);
    await then(naming('weapon'), typed('Widowmaker'))(rowan);
    await Promise.all([rowan.waitForNavigation(), rowan.press('#rz-name', 'Enter')]);
    check('a name: Enter shows it', await rowan.locator('.rz-looks dd').allTextContents(), ['Level 8 \u00b7 Widowmaker', 'Weapon: Widowmaker']);
    await rowan.fill('#rz-name', 'Something Else');
    const gold = await rowan.locator('.rz-lodgebar .rz-button-primary').getAttribute('aria-label');
    await buy(rowan);
    check('a name: the button buys the one it says', [gold, await rowan.locator('.rz-answer h2').textContent()], ['Name It Widowmaker, 50 points', 'Your Weapon Is Now Widowmaker']);
    // The talk under a purchase's answer posts to the lodge, and its feed names the lodge's section.
    await rowan.fill('.rz-talkform input[name=insertcommentary]', 'A fine name.');
    await Promise.all([rowan.waitForNavigation(), rowan.click('.rz-talkform input[type=submit]')]);
    check('the talk under an answer: the lodge, with the line said', [/lodge\.php\?comment=1/.test(rowan.url()), await rowan.locator('.rz-comments').last().textContent().then((t) => t.includes('A fine name.')), await rowan.locator('.rz-answer').count()], [true, true, 0]);
    // Two presses on a slow page act once.
    await set(rowan, ...calm);
    await rowan.goto(base + 'lodge.php');
    const sent = [];
    rowan.on('request', (r) => { if (r.method() === 'POST' && /op=nights/.test(r.url())) sent.push(r.url()); });
    await rowan.route(/op=nights/, async (route) => { await new Promise((r) => setTimeout(r, 700)); await route.continue(); });
    const first = rowan.locator('.rz-lodge-wares form button').first();
    await Promise.all([rowan.waitForNavigation(), (async () => { await first.click({ noWaitAfter: true }); await first.click({ noWaitAfter: true, force: true, timeout: 500 }).catch(() => {}); })()]);
    await rowan.unroute(/op=nights/);
    check('ten nights: a second tap while the page loads sends nothing', sent.length, 1);
    // Last, without scripts: a second sign-in of the same player ends the first one's session.
    const bare = await open({ javaScriptEnabled: false });
    for (const width of [390, 1280]) {
      await bare.setViewportSize({ width, height: 844 });
      const keep = async (name) => { if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true }); };
      await set(bare, ...calm);
      await bare.goto(base + 'lodge.php');
      await keep('lodge');
      await shown('mount', 'Biscuit')(bare);
      await keep('name');
      await buy(bare);
      await keep('named');
      check(`a name at ${width}, no scripts`, await bare.locator('.rz-answer h2').textContent(), 'Your Mount Is Now Biscuit');
      await set(bare, ...calm);
      await then(go('lodge.php'), press('.rz-lodge-wares form button'))(bare);
      check(`ten nights at ${width}, no scripts`, await bare.locator('.rz-answer h2').textContent(), 'Ten Nights, Paid');
      await set(bare, ...calm, named('nights', 2));
      await bare.goto(base + 'inn.php?op=room');
      await keep('room');
    }
    await press('.rz-next-form button')(bare);
    check('a paid night, no scripts: signed out', [/(?:index|home)\.php/.test(bare.url()), await bare.locator('input[name=password]').count()], [true, 1]);
  }

  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
