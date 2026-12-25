// Maintenance task 58: the shops in Chromium. Run by shops.py, which installs the game, makes the player and serves it
// (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node shops.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_SHOPS_PICTURES;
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
  // The player as the drawings have them, and the game's own items, animals and companions.
  const calm = [
    ["UPDATE accounts SET gold=4200,goldinbank=3741,gems=6,weapon='Broadsword',weapondmg=8,weaponvalue=2400,armor='Chain Mail',armordef=8,armorvalue=2400,attack=16,defense=16,hashorse=1,fedmount=0,bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=4", []],
    ['UPDATE weapons SET value=2250 WHERE level=0 AND damage=6', []], ['UPDATE companions SET companioncostgold=573 WHERE companionid=1', []],
  ];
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
  const wounded = [['UPDATE accounts SET gold=200,companions=? WHERE acctid=4', ['']]];
  const companion = (name, hp, max) => `s:${name.length}:"${name}";a:12:{s:4:"name";s:${name.length}:"${name}";s:9:"hitpoints";i:${hp};s:12:"maxhitpoints";i:${max};s:6:"attack";i:5;s:7:"defense";i:5;s:9:"abilities";a:4:{s:5:"fight";b:1;s:4:"heal";i:0;s:5:"magic";i:0;s:6:"defend";b:0;}s:9:"dyingtext";s:0:"";s:7:"healmsg";s:0:"";s:16:"healcompanionmsg";s:0:"";s:12:"magicfailmsg";s:0:"";s:13:"allowinshades";b:0;s:10:"allowinpvp";b:0;}`;
  const company = (...list) => `a:${list.length}:{${list.map(([n, h, m]) => companion(n, h, m)).join('')}}`;
  const hurt = [['UPDATE accounts SET gold=200,companions=? WHERE acctid=4', [company(['Mortimer teh javelin man', 42, 180], ['Florenz', 1, 95], ['Old Bram', 80, 90])]]];
  const dwarf = [['UPDATE accounts SET location=? WHERE acctid=4', ['Qexelcrag']]];
  const cases = {
    'weapons': [go('weapons.php')], 'armor': [go('armor.php')], 'stables': [go('stables.php')], 'camp': [go('mercenarycamp.php')],
    'weapons-fold': [then(go('weapons.php'), async (page) => page.click('.rz-weaker > summary'))],
    'camp-wounded': [go('mercenarycamp.php'), hurt],
    'ask-sell': [then(go('stables.php'), press('.rz-yours-does a'))],
    'ask-trade': [then(go('stables.php'), press('.rz-ware a.button >> text=Trade Up'))],
    'weapons-bought': [then(go('weapons.php'), press('.rz-ware form button'))],
    'armor-bought': [then(go('armor.php'), press('.rz-ware form button'))],
    'weapons-gone': [then(go('weapons.php'), async (page) => set(page, ['UPDATE weapons SET level=250 WHERE level=0 AND damage=9', []]), press('.rz-ware form button'), async (page) => set(page, ['UPDATE weapons SET level=0 WHERE level=250', []]))],
    'stables-bought': [then(go('stables.php'), press('.rz-ware a.button >> text=Trade Up'), press('.rz-askbar form button'))],
    'stables-sold': [then(go('stables.php'), press('.rz-yours-does a'), press('.rz-askbar form button'))],
    'stables-fed': [then(go('stables.php'), press('.rz-yours-does form button'))],
    'stables-short': [then(go('stables.php'), press('.rz-short-link'))],
    'camp-hired': [then(go('mercenarycamp.php'), press('.rz-ware form button'))],
    'camp-healed': [then(go('mercenarycamp.php'), press('.rz-ware form button')), hurt],
    'refused-theft': [then(go('weapons.php'), async (page) => set(page, ['UPDATE accounts SET gold=0 WHERE acctid=4', []]), press('.rz-ware form button'))],
    'refused-many': [then(go('mercenarycamp.php'), async (page) => set(page, ['UPDATE accounts SET companions=? WHERE acctid=4', [company(['Old Friend', 10, 10])]]), press('.rz-ware form button'))],
    'camp-dwarves': [go('mercenarycamp.php'), dwarf],
  };
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(rowan, ['UPDATE accounts SET location=? WHERE acctid=4', ['Degolburg']], ...calm, ...queries);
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

  // The first screens: what is whole over the tabs, and what is first to press.
  const bottoms = (page, selector) => page.$$eval(selector, (all) => all.map((e) => Math.round(e.getBoundingClientRect().bottom + scrollY)));
  const tops = (page, selector) => page.$$eval(selector, (all) => all.map((e) => Math.round(e.getBoundingClientRect().top + scrollY)));
  const screens = [
    ['weapons', go('weapons.php'), ['.rz-yours', 1], ['.rz-ware form button', 3], 2],
    ['armor', go('armor.php'), ['.rz-yours', 1], ['.rz-ware form button', 3], 2],
    ['stables', go('stables.php'), ['.rz-yours', 1], ['.rz-ware a.button:has-text("Trade Up")', 1], 1],
    ['camp', go('mercenarycamp.php'), ['.rz-wares-head', 1], ['.rz-ware form button', 2], 2],
    ['weapons-bought', then(go('weapons.php'), press('.rz-ware form button')), ['.rz-answer', 1], ['.rz-answer', 1], 1],
    ['armor-bought', then(go('armor.php'), press('.rz-ware form button')), ['.rz-answer', 1], ['.rz-answer', 1], 1],
    ['stables-bought', then(go('stables.php'), press('.rz-ware a.button >> text=Trade Up'), press('.rz-askbar form button')), ['.rz-answer', 1], ['.rz-answer', 1], 1],
    ['camp-hired', then(go('mercenarycamp.php'), press('.rz-ware form button')), ['.rz-answer', 1], ['.rz-answer', 1], 1],
  ];
  for (const [name, reach, [card], [thing, atPhone], atDesk] of screens) {
    for (const [width, height, want] of [[390, 844, atPhone], [1280, 650, atDesk]]) {
      await set(rowan, ['UPDATE accounts SET location=? WHERE acctid=4', ['Degolburg']], ...calm);
      await rowan.setViewportSize({ width, height });
      await reach(rowan);
      const edge = width === 390 ? await rowan.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
      const loc = rowan.locator(thing);
      const count = await loc.count();
      const rects = [];
      for (let n = 0; n < Math.min(count, want); n++) { const r = await loc.nth(n).boundingBox(); rects.push([Math.round(r.y), Math.round(r.y + r.height)]); }
      const whole = rects.filter(([, b]) => b <= edge).length;
      const cardAt = (await tops(rowan, card))[0];
      const cardEnd = (await bottoms(rowan, card))[0];
      // After a purchase, what comes next: the first button or link of the page as it is now.
      const next = rowan.locator('.rz-content .rz-yours-does .button, .rz-content .rz-ware .button').first();
      const after = name.includes('-') && await next.count() ? `, then the first to press ${await next.boundingBox().then((r) => [Math.round(r.y), Math.round(r.y + r.height)])}` : '';
      check(`${name} at ${width} x ${height}: the card ${cardAt} to ${cardEnd}, the first to press ${rects[0]}${after}, ${whole} of ${want} whole over ${edge}`,
        [whole, cardEnd <= edge], [want, true]);
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // Without scripts: the same pages, the fold opens and a purchase goes through.
  const bare = await open({ javaScriptEnabled: false });
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    for (const [name, address] of [['weapons', 'weapons.php'], ['armor', 'armor.php'], ['stables', 'stables.php'], ['camp', 'mercenarycamp.php']]) {
      await set(rowan, ...calm);
      await bare.goto(base + address);
      if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true });
      check(`${name} at ${width}, no scripts: its rows`, (await bare.locator('.rz-ware').count()) > 1, true);
    }
    await set(rowan, ...calm);
    await bare.goto(base + 'weapons.php');
    const before = await bare.locator('.rz-ware:visible').count();
    await bare.click('.rz-weaker > summary');
    check(`weapons at ${width}, no scripts: the fold opens`, [before, await bare.locator('.rz-ware:visible').count()], [7, 15]);
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-ware form button >> nth=0')]);
    check(`weapons at ${width}, no scripts: a purchase`, await bare.locator('.rz-answer h2').textContent(), 'Your New Hedge Trimmers');
    await set(rowan, ...calm);
    await bare.goto(base + 'stables.php');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-yours-does a')]);
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-askbar form button')]);
    check(`stables at ${width}, no scripts: a sale`, await bare.locator('.rz-answer h2').textContent(), 'You Sold Your Pony');
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
