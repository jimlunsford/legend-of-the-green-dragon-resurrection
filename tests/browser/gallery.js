// Maintenance task 67: Thornquill's Gallery in Chromium. Run by gallery.py, which installs the game, makes the player and
// serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node gallery.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_GALLERY_PICTURES;
const ROWAN = 4;
const LOGIN = ['CrawlRowan', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [690, 900], [768, 1024], [900, 800], [901, 800], [975, 800], [1024, 768], [1152, 800], [1280, 650], [1440, 900], [844, 390]];
const GALLERY = 'runmodule.php?module=gallery';
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const visit = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    // A refused press and a refused save answer with 400 or 409, which the browser notes; nothing else may be said.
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
  const pref = (name, value) => ['INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (\'gallery\',?,4,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [name, String(value)]];
  const account = (change) => ['UPDATE accounts SET ' + change + ' WHERE acctid=4', []];
  // The drawings' player: level 8, 1,457 gold, a Human who has beaten the Ettin Warrior and the Steam Elemental.
  const calm = [
    account("gold=1457,gems=6,turns=60,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,weapon='Broadsword',armor='Chain Mail',hashorse=1,level=8,dragonkills=0,dragonpoints='a:0:{}',superuser=0,location='Degolburg',specialinc='',badguy='',bufflist='a:0:{}',companions='a:0:{}',name='Yeoman Rowan',title='Yeoman',ctitle=''"),
    ["DELETE FROM module_userprefs WHERE userid=4 AND modulename IN ('gallery','lodgebook')", []],
    ['DELETE FROM account_pages WHERE acctid=4', []],
    pref('u:c:304', 1), pref('u:c:62', 1),
  ];
  const rich = account('gold=100000');
  const kills = (n, title) => account(`dragonkills=${n},dragonpoints='a:${n}:{${[...Array(n).keys()].map((i) => `i:${i};s:2:"ff";`).join('')}}',title='${title}',name='${title} Rowan'`);
  // Three kills and the third's own title: three titles to take back.
  const rolled = [kills(3, 'Gladiator'), account('gold=6457')];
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
      // A post's dots stand 12px into the card's own edge (maintenance task 96).
      // A long address scrolls inside the box it is typed in, as any text box's words do.
      if (shown(e) && !e.closest('select, svg, input') && e.scrollWidth > e.clientWidth + (e.querySelector('.rz-post-more') ? 13 : 1) && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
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
      const parent = texts.currentNode.parentElement;
      // The village's own tiles hyphenate a long word on the narrowest phones.
      if (!shown(parent) || parent.closest('select, option') || getComputedStyle(parent).hyphens === 'auto') continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, width);

  const rowan = await open();
  const go = (address) => (page) => page.goto(base + address);
  // A phone's fixed tabs cover the last pixels of a page: what is pressed is brought to the middle first.
  const center = async (page, selector) => page.locator(selector).first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
  const press = (selector) => async (page) => { await center(page, selector); await Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]); };
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const choose = (value) => async (page) => { await page.selectOption('#rz-wall', value); await press('.rz-wallpick button')(page); };
  const front = go(GALLERY);
  const wall = go(GALLERY + '&op=wall');
  const rollsPage = go(GALLERY + '&op=rolls');
  // The gallery's editing page until maintenance task 98; its old address leads there.
  const motto = go(GALLERY + '&op=profile');
  const page = (fields) => ['INSERT INTO account_pages (acctid,' + Object.keys(fields).join(',') + ',changed) VALUES (4,' + Object.keys(fields).map(() => '?').join(',') + ',NOW())', Object.values(fields).map(String)];
  const fill = (values) => async (page) => { for (const [name, value] of Object.entries(values)) await page.locator(`[name=${name}]`).evaluate((e, v) => { e.removeAttribute('maxlength'); e.value = v; }, value); };
  const save = press('.rz-daybar button');
  const wrongMotto = { motto: 'x'.repeat(61) };
  const wrongLink = { link3: 'http://example.com' };
  const each = async (page) => { await center(page, '.rz-eachletter > summary'); await page.click('.rz-eachletter > summary'); };
  const colors = async (page) => { await page.goto(base + 'runmodule.php?module=lodgebook&op=colors'); await each(page); await page.fill('#rz-colorname', 'Nobody'); await press('.rz-showme')(page); };
  const points = account('donation=150,donationspent=0');
  const leave = then(front, press('.rz-wayout'));

  const cases = {
    'front': [front],
    'front-bought-face': [front, [pref('o:d', 1), pref('shown', 'd'), kills(1, 'Page')]],
    'wall': [wall],
    'wall-rich': [wall, [rich]],
    'wall-masters': [then(wall, choose('masters'))],
    'wall-level1': [then(wall, choose('level1'))],
    'wall-level18': [then(wall, choose('level18'))],
    'wall-dragon-locked': [then(wall, choose('dragon'))],
    'wall-dragon': [then(wall, choose('dragon')), [kills(1, 'Page'), rich]],
    'wall-yours': [then(wall, choose('yours')), [pref('o:r:elf', 1), pref('o:c:304', 1), pref('shown', 'c:304')]],
    'bought': [then(wall, press('.rz-frame-card form button'))],
    'shown-again': [then(wall, press('.rz-frame-card form button >> text=Show This')), [pref('o:r:elf', 1)]],
    'own-race': [then(wall, press('.rz-frame-card form button >> text=Show This')), [pref('o:r:elf', 1), pref('shown', 'r:elf')]],
    'short-meanwhile': [then(wall, async (page) => set(page, account('gold=10')), press('.rz-frame-card form button'))],
    'rolls': [rollsPage, rolled],
    'rolls-short': [rollsPage, [kills(3, 'Gladiator'), account('gold=10')]],
    'rolls-none': [rollsPage],
    'title-read': [then(rollsPage, press('.rz-ware form button')), rolled],
    'motto': [motto, [page({ motto: 'Hunt at dusk.', link1: 'https://example.com' })]],
    'motto-long-link': [motto, [page({ link1: 'https://example.com/' + 'w'.repeat(180) })]],
    'motto-saved': [then(motto, fill({ motto: 'Hunt at dusk.' }), save)],
    'motto-refused': [then(motto, fill({ ...wrongMotto, ...wrongLink }), save)],
    'motto-blocked-low': [motto, [page({ motto: '`iBlocked for inappropriate usage`i', mottoblocked: 1 }), account('level=2')]],
    'motto-low': [motto, [account('level=2')]],
    'own-page': [go('bio.php?char=4')],
    'left': [leave],
    'colors-refused': [colors, [points]],
  };
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(rowan, ...calm, ...queries);
    await reach(rowan);
    const found = [];
    for (const [width, height] of SIZES) {
      await rowan.setViewportSize({ width, height });
      found.push(...(await wrong(rowan, width)).map((what) => `${width}: ${what}`));
      await picture(rowan, `${name}-${width}`);
    }
    await rowan.setViewportSize({ width: 1280, height: 650 });
    check(`${name}: nothing sideways, cut, broken, small or faint at fourteen sizes`, found, []);
  }

  // The first screens: what is whole over the tabs.
  const rects = async (page, selector, want) => {
    const loc = page.locator(selector);
    const found = [];
    for (let n = 0; n < Math.min(await loc.count(), want); n++) { const r = await loc.nth(n).boundingBox(); found.push([Math.round(r.y), Math.round(r.y + r.height)]); }
    return found;
  };
  const edgeOf = async (page, width, height) => width <= 600 ? page.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
  const screens = [
    ['front', front, [], { 390: [['.rz-face', 1], ['.rz-face-ways a', 2]], 1280: [['.rz-face', 1], ['.rz-face-ways a', 2]] }],
    ['wall', wall, [], { 390: [['.rz-wallpick', 1], ['.rz-frame-card', 2]], 1280: [['.rz-wallpick', 1], ['.rz-frame-card', 4]] }],
    ['bought', then(wall, press('.rz-frame-card form button')), [], { 390: [['.rz-answer', 1]], 1280: [['.rz-answer', 1]] }],
    ['rolls', rollsPage, rolled, { 390: [['.rz-ware', 3]], 1280: [['.rz-ware', 3]] }],
    ['title-read', then(rollsPage, press('.rz-ware form button')), rolled, { 390: [['.rz-answer', 1]], 1280: [['.rz-answer', 1]] }],
    ['motto', motto, [], { 390: [['.rz-facepicks > label', 1]], 1280: [['.rz-facepicks > label', 1]] }],
  ];
  for (const [name, reach, queries, per] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(rowan, ...calm, ...queries);
      await rowan.setViewportSize({ width, height });
      await reach(rowan);
      await rowan.evaluate(() => scrollTo(0, 0));
      const edge = await edgeOf(rowan, width, height);
      const parts = [], whole = [], all = [];
      for (const [selector, want] of per[width]) {
        const found = await rects(rowan, selector, want);
        parts.push(`${selector} ${JSON.stringify(found)}`);
        whole.push(found.filter(([, b]) => b <= edge).length);
        all.push(want);
      }
      check(`${name} at ${width} x ${height}: ${parts.join('; ')}, over ${edge}`, whole, all);
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // The list of walls on the narrowest phone: what is chosen stands whole beside the arrow (maintenance task 89b; until then its last letters were cut).
  await set(rowan, ...calm);
  await rowan.setViewportSize({ width: 320, height: 640 });
  await wall(rowan);
  const list = await rowan.locator('#rz-wall').evaluate((e) => {
    const alone = e.cloneNode(false);
    alone.append(e.selectedOptions[0].cloneNode(true));
    alone.removeAttribute('id');
    alone.style.cssText = 'position:absolute;flex:none;min-width:0;width:max-content';
    e.parentNode.append(alone);
    const needs = alone.getBoundingClientRect().width;
    alone.remove();
    return { words: e.selectedOptions[0].textContent, needs: Math.ceil(needs), has: Math.floor(e.getBoundingClientRect().width) };
  });
  check(`the list at 320: "${list.words}" needs ${list.needs}px of ${list.has}`, [list.words, list.needs <= list.has], ['Races and Level 8', true]);

  // A refused page opens at its first wrong box: the reason and the box on the first screen.
  const refused = [
    ['motto', then(motto, fill(wrongMotto), save), [], '#rz-page-motto', '#rz-page-why'],
    ['link', then(motto, fill(wrongLink), save), [], '#rz-page-link3', '#rz-page-why'],
    ['colors', colors, [points], '#rz-colorname', '#rz-colorname-why'],
  ];
  const opensThere = async (who, page) => {
    for (const [name, reach, queries, box, why] of refused) {
      await set(rowan, ...calm, ...queries);
      await page.setViewportSize({ width: 390, height: 844 });
      await reach(page);
      await page.waitForTimeout(300);
      const edge = await edgeOf(page, 390, 844);
      const at = async (selector) => page.locator(selector).evaluate((e) => [Math.round(e.getBoundingClientRect().top), Math.round(e.getBoundingClientRect().bottom)]);
      const [l, b, w] = [await at(`label[for=${box.slice(1)}]`), await at(box), await at(why)];
      const hash = await page.evaluate(() => location.hash);
      check(`a refused ${name}, ${who}: opened at ${hash}, the label ${l}, the box ${b}, the reason ${w}, over ${edge}`,
        [hash, l[0] >= 0 && b[0] >= 0 && b[1] <= edge && w[1] <= edge], [why, true]);
      if (pictures) await page.screenshot({ path: `${pictures}/refused-${name}-${who.replace(' ', '-')}.png` });
    }
  };
  await opensThere('scripts', rowan);
  // A name shown, which is no refusal, opens at the top.
  await set(rowan, ...calm, points);
  await rowan.goto(base + 'runmodule.php?module=lodgebook&op=colors');
  await each(rowan);
  await rowan.fill('#rz-colorname', '`1Rowan');
  await press('.rz-showme')(rowan);
  check('a name shown opens at the top', await rowan.evaluate(() => scrollY), 0);
  // Odile's line stands over the village's map.
  await set(rowan, ...calm);
  await leave(rowan);
  check('leaving: the line over the map', await rowan.locator('.rz-parting').count(), 1);

  // Without scripts, in a second browser, whose sign-in ends the first one's: the refused pages, the list, a purchase, a
  // title and a save.
  const bare = await open({ javaScriptEnabled: false });
  await opensThere('no scripts', bare);
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    for (const [name, address] of [['front', GALLERY], ['wall', GALLERY + '&op=wall'], ['rolls', GALLERY + '&op=rolls'], ['motto', GALLERY + '&op=profile']]) {
      await set(bare, ...calm, ...(name === 'rolls' ? rolled : []));
      await bare.goto(base + address);
      if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true });
      check(`${name} at ${width}, no scripts: nothing sideways`, await bare.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    }
    await set(bare, ...calm, pref('o:r:elf', 1));
    await bare.goto(base + GALLERY + '&op=wall');
    await choose('yours')(bare);
    check(`the wall at ${width}, no scripts: the list`, await bare.locator('.rz-wares-head').first().textContent(), 'Yours');
    await set(bare, ...calm);
    await bare.goto(base + GALLERY + '&op=wall');
    await press('.rz-frame-card form button')(bare);
    check(`the wall at ${width}, no scripts: a purchase`, await bare.locator('.rz-answer h2').textContent(), 'Elf, Yours for Good');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-bought-${width}.png`, fullPage: true });
    await set(bare, ...calm, ...rolled);
    await bare.goto(base + GALLERY + '&op=rolls');
    await press('.rz-ware form button')(bare);
    check(`the rolls at ${width}, no scripts: a title`, (await bare.locator('.rz-answer h2').textContent()).startsWith('You Are '), true);
    await set(bare, ...calm);
    await bare.goto(base + GALLERY + '&op=profile');
    await bare.fill('#rz-page-motto', 'Hunt at dusk.');
    await save(bare);
    check(`the motto at ${width}, no scripts: saved`, (await bare.locator('.rz-boardline').textContent()).trim(), 'Your page is saved.');
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
