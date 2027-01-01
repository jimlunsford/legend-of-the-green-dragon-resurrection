// Maintenance task 72: the help and About, in Chromium. Run by help_and_about.py, which installs the game, makes the player and
// a host's module and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may
// skip in CI"). node help_and_about.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_HELP_PICTURES;
const LOGIN = ['CrawlRowan', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1280, 650], [1440, 900], [844, 390]];
const LONG = 'W'.repeat(80);
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const watch = (page) => {
    page.on('console', (m) => { if (m.type() === 'error' || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    return page;
  };
  const open = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = watch(await context.newPage());
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', LOGIN[0]);
    await page.fill('input[name=password]', LOGIN[1]);
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': '4' });
    return page;
  };
  const set = async (page, ...queries) => {
    const answer = await (await page.request.post(base + 'crawl-set.php', { data: queries })).text();
    if (answer !== 'ok') throw new Error(answer);
  };
  const setting = (name, value) => ['INSERT INTO settings (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [name, String(value)]];
  const active = (on, ...names) => [`UPDATE modules SET active=? WHERE FIND_IN_SET(modulename,?)`, [on, names.join(',')]];
  const picture = async (page, name) => {
    if (!pictures) return;
    await page.evaluate(() => { for (const img of document.querySelectorAll('img')) img.loading = 'eager'; });
    await page.waitForFunction(() => [...document.images].every((img) => img.complete));
    await page.screenshot({ path: `${pictures}/${name}.png` });
    await page.screenshot({ path: `${pictures}/${name}-whole.png`, fullPage: true });
  };

  // What is wrong with the page at this size: too wide, something cut, a word broken, a target too small, text too faint.
  const wrong = (page, width, long) => page.evaluate(([width, long]) => {
    const found = [];
    if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
    const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
    const main = document.querySelector('.rz-main');
    for (const e of main.querySelectorAll('*')) {
      if (shown(e) && !e.closest('svg') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
    }
    if (width <= 600) for (const e of main.querySelectorAll('a, button, summary')) {
      const rects = [...e.getClientRects()], w = Math.max(...rects.map((r) => r.width)), h = Math.max(...rects.map((r) => r.height));
      if (shown(e) && (w < 43.9 || h < 43.9)) found.push(`small ${e.textContent.trim().slice(0, 30)} ${Math.round(w)}x${Math.round(h)}`);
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
      // An address or a path of its own has to break where it stands, and a name of 80 letters.
      if ((word[0].match(/[/.:_]/g) || []).length > 2 || long || !shown(parent) || getComputedStyle(parent).hyphens === 'auto') continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, [width, !!long]);

  const calm = [
    ["UPDATE accounts SET gold=1457,gems=6,turns=60,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,weapon='Broadsword',armor='Chain Mail',alive=1,superuser=0,badguy='',specialinc='' WHERE acctid=4", []],
    active(0, 'cities', 'crawlhost'), active(1, 'dag', 'lodgebook'), ["DELETE FROM modules WHERE modulename LIKE 'crawlrow%'", []],
    setting('pvp', 1), setting('allowgoldtransfer', 1), setting('daysperday', 4), setting('impressum', ''),
  ];
  const row = (n, name, author, download) => ["INSERT INTO modules (modulename,active,version,formalname,moduleauthor,category,download) VALUES (?,1,'1.1',?,?,'Crawled',?)", ['crawlrow' + n, name, author, download]];
  const HOST = 'Run by `^the host`0, at <example.invalid>.\nWrite to them.';
  const go = (address) => (page) => page.goto(base + address);
  const unfolded = (address) => async (page) => { await page.goto(base + address); await page.evaluate(() => { for (const e of document.querySelectorAll('.rz-fold')) e.open = true; }); };
  const cases = {
    'help': [go('petition.php?op=faq')],
    'help-five': [go('petition.php?op=faq'), [active(1, 'cities', 'crawlhost')]],
    'primer': [go('petition.php?op=primer')],
    'primer-no-fights': [go('petition.php?op=primer'), [setting('pvp', 0), setting('daysperday', 1)]],
    'questions': [go('petition.php?op=faq1')],
    'questions-open': [unfolded('petition.php?op=faq1')],
    'spoilers': [go('petition.php?op=faq2')],
    'spoilers-open': [unfolded('petition.php?op=faq2')],
    'technical': [go('petition.php?op=faq3')],
    'technical-open': [unfolded('petition.php?op=faq3')],
    'travel': [unfolded('runmodule.php?module=cities&op=faq'), [active(1, 'cities')]],
    'about': [go('about.php')],
    'about-host': [go('about.php'), [setting('impressum', HOST)]],
    'license': [go('about.php?op=license')],
    'modules': [go('about.php?op=listmodules'), [active(1, 'cities')]],
    'modules-kinds': [go('about.php?op=listmodules'), [row(1, LONG, `Ann ${LONG}<br>Changed by <a href='https://example.invalid/bob'>Bob</a> and <a href='https://example.invalid/c'>Cy</a>`, 'https://example.invalid/a.zip'),
      row(2, 'Not Given Out', 'Ann<br>Bob', 'Not publicly released'), row(3, 'Nothing Said', '', '')], true],
    'modules-none': [go('about.php?op=listmodules'), [['UPDATE modules SET active=0', []]]],
    'settings': [go('about.php?op=setup')],
    'settings-host': [go('about.php?op=setup'), [active(1, 'crawlhost')], true],
    'settings-off': [go('about.php?op=setup'), [setting('pvp', 0), setting('allowgoldtransfer', 0), active(0, 'dag')]],
  };
  const look = async (page, name, long) => {
    const found = [];
    for (const [width, height] of SIZES) {
      await page.setViewportSize({ width, height });
      found.push(...(await wrong(page, width, long)).map((what) => `${width}: ${what}`));
      await picture(page, `${name}-${width}`);
    }
    await page.setViewportSize({ width: 1280, height: 650 });
    check(`${name}: nothing sideways, cut, broken, small or faint at eleven sizes`, found, []);
  };
  const rowan = await open();
  // 1.1.2's list and tables are gone with every module off: which ones were on.
  const kept = ['cedrikspotions', 'crazyaudrey', 'dag', 'darkhorse', 'drinks', 'fairy', 'findgem', 'findgold', 'foilwench', 'game_dice', 'game_stones', 'glowingstream', 'goldmine', 'lodgebook', 'lovers', 'outhouse',
    'racedwarf', 'raceelf', 'racehuman', 'racetroll', 'sethsong', 'specialtydarkarts', 'specialtymysticpower', 'specialtythiefskills', 'criersboard', 'gallery', 'haberdasher'];
  for (const [name, [reach, queries = [], long = false]] of Object.entries(cases)) {
    await set(rowan, active(1, ...kept), ...calm, ...queries);
    await reach(rowan);
    await look(rowan, name, long);
    check(`${name}: one title, no menu, no picture, no tab for Go`, await rowan.evaluate(() => [document.querySelectorAll('h1').length, document.querySelectorAll('.rz-nav').length, document.querySelectorAll('.rz-scene').length,
      [...document.querySelectorAll('.rz-tab')].some((e) => e.textContent.trim() === 'Go')]), [1, 0, 0, false]);
    check(`${name}: no color in the page's own text`, await rowan.evaluate(() => {
      const text = getComputedStyle(document.querySelector('.rz-content')).color;
      return [...document.querySelectorAll('.rz-content [class^="col"]')].filter((e) => e.checkVisibility() && !e.closest('.rz-help-module, .rz-about-host') && getComputedStyle(e).color !== text).map((e) => e.textContent.slice(0, 40));
    }), []);
  }
  await set(rowan, active(1, ...kept), ...calm, setting('impressum', HOST));
  await rowan.goto(base + 'about.php');
  check('the server\'s own words keep their colors', await rowan.evaluate(() => {
    const e = document.querySelector('.rz-about-host .colLtYellow');
    return [e.textContent, getComputedStyle(e).color !== getComputedStyle(document.querySelector('.rz-content')).color, document.querySelector('.rz-about-host > hr').checkVisibility()];
  }), ['the host', true, true]);
  await set(rowan, ...calm);
  await rowan.goto(base + 'about.php');
  check('with none there is no line under the text', await rowan.evaluate(() => document.querySelector('.rz-about-host > hr').checkVisibility()), false);

  // The first screens: what is whole over the tabs.
  const rects = async (page, selector, want) => {
    const loc = page.locator(selector);
    const found = [];
    for (let n = 0; n < Math.min(await loc.count(), want); n++) { const r = await loc.nth(n).boundingBox(); found.push([Math.round(r.y), Math.round(r.y + r.height)]); }
    return found;
  };
  const edgeOf = async (page, width, height) => width <= 600 ? page.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
  const screens = [
    ['help', go('petition.php?op=faq'), [['.rz-topics a', 4]]],
    ['primer', go('petition.php?op=primer'), [['.rz-parts a', 6], ['.rz-primer > h2', 1]]],
    ['questions', go('petition.php?op=faq1'), [['.rz-fold > summary', 5]]],
    ['about', go('about.php'), [['.rz-boardtabs > a', 4], ['#rz-about-now > p', 1]]],
    ['modules', go('about.php?op=listmodules'), [['.rz-about-credit', 1], ['.rz-modsource > a', 1]]],
    ['settings', go('about.php?op=setup'), [['.rz-vals > div', 7]]],
  ];
  for (const [name, reach, parts] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(rowan, ...calm);
      await rowan.setViewportSize({ width, height });
      await reach(rowan);
      await rowan.evaluate(() => scrollTo(0, 0));
      const edge = await edgeOf(rowan, width, height);
      const said = [], whole = [];
      for (const [selector, want] of parts) {
        const found = await rects(rowan, selector, want);
        said.push(`${selector} ${JSON.stringify(found)}`);
        whole.push(found.filter(([, b]) => b <= edge).length);
      }
      check(`${name} at ${width} x ${height}: ${said.join('; ')}, over ${edge}`, whole, parts.map(([, want]) => want));
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // A question opens and closes by its line; the first one of its page stands open.
  const folds = (page) => page.evaluate(() => [...document.querySelectorAll('.rz-fold')].map((e) => e.open));
  const folding = async (page, name, press) => {
    await page.goto(base + 'petition.php?op=faq1');
    const before = await folds(page);
    check(`${name}: the first question stands open, the rest closed`, [before.length, before.filter(Boolean).length, before[0]], [19, 1, true]);
    await press(page.locator('.rz-fold > summary').nth(1));
    check(`${name}: a press opens the second`, [(await folds(page)).slice(0, 3), await page.locator('.rz-fold').nth(1).locator('p').first().isVisible()], [[true, true, false], true]);
    await press(page.locator('.rz-fold > summary').nth(1));
    check(`${name}: and closes it`, (await folds(page)).slice(0, 3), [true, false, false]);
  };
  await folding(rowan, 'a mouse', (line) => line.click());
  await folding(rowan, 'a key', (line) => line.press('Enter'));

  // The primer's links bring each heading into view, under nothing.
  for (const [width, height] of [[390, 844], [1280, 650]]) {
    await rowan.setViewportSize({ width, height });
    await rowan.goto(base + 'petition.php?op=primer');
    const ids = await rowan.locator('.rz-parts a').evaluateAll((all) => all.map((a) => a.getAttribute('href')));
    const seen = [];
    for (const id of ids) {
      await rowan.evaluate(() => scrollTo(0, 0));
      await rowan.click(`.rz-parts a[href="${id}"]`);
      seen.push(await rowan.evaluate((id) => { const e = document.querySelector(id), r = e.getBoundingClientRect(); const top = document.elementFromPoint(r.left + 4, r.top + r.height / 2); return r.top >= 0 && r.bottom <= innerHeight && (top === e || e.contains(top)); }, id));
    }
    check(`the primer's six links at ${width}`, seen, Array(6).fill(true));
  }

  // Without scripts, in a second browser, whose sign-in ends the first one's.
  const bare = await open({ javaScriptEnabled: false });
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    await set(bare, ...calm, active(1, 'cities', 'crawlhost'), setting('impressum', HOST));
    for (const [name, address] of [['help', 'petition.php?op=faq'], ['primer', 'petition.php?op=primer'], ['questions', 'petition.php?op=faq1'], ['spoilers', 'petition.php?op=faq2'], ['technical', 'petition.php?op=faq3'],
      ['travel', 'runmodule.php?module=cities&op=faq'], ['about', 'about.php'], ['license', 'about.php?op=license'], ['modules', 'about.php?op=listmodules'], ['settings', 'about.php?op=setup']]) {
      await bare.goto(base + address);
      if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true });
      check(`${name} at ${width}, no scripts: nothing sideways`, await bare.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    }
    await folding(bare, `no scripts at ${width}`, (line) => line.click());
  }

  // A visitor.
  const visitor = watch(await (await browser.newContext({ viewport: { width: 1280, height: 650 } })).newPage());
  await set(rowan, ...calm, active(1, 'cities'));
  for (const [name, address] of [['help', 'petition.php?op=faq'], ['primer', 'petition.php?op=primer'], ['travel', 'runmodule.php?module=cities&op=faq'], ['about', 'about.php'], ['license', 'about.php?op=license'],
    ['modules', 'about.php?op=listmodules'], ['settings', 'about.php?op=setup']]) {
    await visitor.goto(base + address);
    await look(visitor, `visitor-${name}`);
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
