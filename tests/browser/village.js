// Maintenance task 56: the village's map, its square and the strip under the header, in Chromium. Run by village.py, which installs
// the game, prepares the accounts and what they said, and serves it (tap_targets.py's harness); CI has no browser, so this is a
// local check (CLAUDE.md, "No test may skip in CI").
// node village.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_VILLAGE_PICTURES;
const STAFF = 1, ROWAN = 4;
const LOGINS = { [STAFF]: ['CrawlAdmin', 'Synthetic crawl admin password'], [ROWAN]: ['CrawlRowan', 'Synthetic crawl player password'] };
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [691, 900], [768, 1024], [900, 800], [901, 800], [976, 800], [1024, 768], [1152, 800], [1280, 650], [1440, 900], [844, 390]];
const CITIES = ['cities', 'racehuman', 'raceelf', 'racedwarf', 'racetroll'];
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const open = async (account, options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    page.on('console', (m) => { if (m.type() === 'error' || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', LOGINS[account][0]);
    await page.fill('input[name=password]', LOGINS[account][1]);
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': String(account) });
    return page;
  };
  const set = async (page, ...queries) => {
    const answer = await (await page.request.post(base + 'crawl-set.php', { data: queries })).text();
    if (answer !== 'ok') throw new Error(answer);
  };
  const setting = (name, value) => ['REPLACE INTO settings (setting,value) VALUES (?,?)', [name, String(value)]];
  const cities = (on) => [`UPDATE modules SET active=${on ? 1 : "(modulename='racehuman')"} WHERE modulename IN ('${CITIES.join("','")}')`, []];
  const at = (place, home) => [['UPDATE accounts SET location=? WHERE acctid IN (1,4)', [place]],
    ...[STAFF, ROWAN].map((id) => ['REPLACE INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', ['cities', 'homecity', id, home]])];
  const picture = async (page, name) => { if (pictures) await page.screenshot({ path: `${pictures}/${name}.png`, fullPage: true }); };

  // What is wrong with the page at this size: too wide, a name or a line cut, a target too small, text too faint, a picture not there.
  const wrong = (page, width) => page.evaluate((width) => {
    const found = [];
    if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
    const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
    for (const e of document.querySelectorAll('.rz-place, .rz-place > b, .rz-place > small, .rz-map .rz-also a, .rz-map .button, .rz-sight *, .rz-content')) {
      if (shown(e) && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.slice(0, 40));
    }
    // No word of a tile or a quiet link is broken in two, but for the one that is wider than a tile at 320.
    for (const e of document.querySelectorAll('.rz-place > b, .rz-place > small, .rz-map .rz-also a span:not(.rz-key)')) {
      if (!shown(e)) continue;
      const texts = document.createTreeWalker(e, NodeFilter.SHOW_TEXT);
      while (texts.nextNode()) for (const word of texts.currentNode.data.matchAll(/\S+/g)) {
        if (width === 320 && word[0] === 'Haberdashery') continue;
        const range = document.createRange();
        range.setStart(texts.currentNode, word.index);
        range.setEnd(texts.currentNode, word.index + word[0].length);
        if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
      }
    }
    for (const e of document.querySelectorAll('.rz-map img')) { e.loading = 'eager'; }
    // On a phone the quiet links stand two a row, each as wide as the other, and the log out alone across both.
    if (width <= 600) for (const e of document.querySelectorAll('.rz-map .rz-also a')) {
      if (Math.abs(e.getBoundingClientRect().width - e.parentElement.getBoundingClientRect().width) > 1) found.push('narrow ' + e.textContent);
    }
    if (width <= 600) for (const e of document.querySelectorAll('.rz-content a, .rz-content button, .rz-content input:not([type=hidden])')) {
      const r = e.getBoundingClientRect();
      if (shown(e) && !e.name?.startsWith('chars') && (r.width < 43.9 || r.height < 43.9)) found.push(`small ${(e.textContent || e.name).trim().slice(0, 30)} ${Math.round(r.width)}x${Math.round(r.height)}`);
    }
    const parts = (color) => (color.match(/[\d.]+/g) || []).map(Number);
    const light = ([r, g, b]) => [r, g, b].map((v) => (v /= 255) <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4).reduce((sum, v, n) => sum + v * [0.2126, 0.7152, 0.0722][n], 0);
    const walk = document.createTreeWalker(document.querySelector('.rz-content'), NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) {
      const e = walk.currentNode.parentElement;
      if (!walk.currentNode.textContent.trim() || !shown(e)) continue;
      let ground = e;
      while (ground && (parts(getComputedStyle(ground).backgroundColor)[3] ?? 1) < 1) ground = ground.parentElement;
      const [a, b] = [light(parts(getComputedStyle(e).color)), light(parts(getComputedStyle(ground).backgroundColor))];
      const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
      if (ratio < 4.5) found.push('faint ' + ratio.toFixed(2) + ' ' + walk.currentNode.textContent.trim().slice(0, 30));
    }
    return [...new Set(found)];
  }, width);
  const across = (page) => page.$$eval('.rz-places > li', (all) => all.filter((li) => li.getBoundingClientRect().top === all[0].getBoundingClientRect().top).length);
  const box = (page, selector, place = 0) => page.$$eval(selector, (all, place) => { const e = all.at(place); if (!e) return null; const r = e.getBoundingClientRect(); return [Math.round(r.top + scrollY), Math.round(r.bottom + scrollY)]; }, place);

  const pages = { [ROWAN]: await open(ROWAN), [STAFF]: await open(STAFF) };
  const main = [cities(false), ...at('Degolburg', '')];
  const none = [setting('pvp', 1), setting('allowclans', 1), setting('enablecompanions', 1), setting('crawl_closes', 0)];
  const cases = {
    'the main village': [ROWAN, main], 'the main village, staff': [STAFF, main],
    'after an event': [ROWAN, [...main], [["UPDATE accounts SET specialinc='module:crawlvillage' WHERE acctid=4", []]]],
    'the talk closed': [ROWAN, [...main, setting('crawl_closes', 1)]],
    'three things off': [ROWAN, [...main, setting('pvp', 0), setting('allowclans', 0), setting('enablecompanions', 0)]],
    'the capital, at home elsewhere': [ROWAN, [cities(true), ...at('Degolburg', 'Romar')]],
    ...Object.fromEntries(['Romar', 'Glorfindal', 'Qexelcrag', 'Glukmoore'].map((name) => [name, [ROWAN, [cities(true), ...at(name, name)]]])),
  };
  for (const [name, [account, queries, each = []]] of Object.entries(cases)) {
    const page = pages[account];
    await set(page, ...none, ...queries);
    const found = [], rows = {};
    for (const [width, height] of SIZES) {
      await page.setViewportSize({ width, height });
      if (each.length) await set(page, ...each);
      const answer = await page.goto(base + 'village.php');
      if (answer.status() !== 200 || !(await page.$('.rz-map'))) found.push(`${width}: ${answer.status()}, no map`);
      found.push(...(await wrong(page, width)).map((what) => `${width}: ${what}`));
      await page.waitForFunction(() => [...document.querySelectorAll('.rz-map img')].every((img) => img.complete && img.naturalWidth === 368));
      rows[width] = await across(page);
      const [strip, panel] = await page.evaluate(() => { const s = document.querySelector('.rz-strip').getBoundingClientRect(), c = document.querySelector('.rz-character').getBoundingClientRect(), m = document.querySelector('.rz-main').getBoundingClientRect(); return [s.height > 0, c.top < m.bottom]; });
      if (strip !== (width > 600 && width <= 900) || panel !== (width > 900)) found.push(`${width}: strip ${strip}, panel beside ${panel}`);
      await picture(page, `${name.replace(/\W+/g, '-')}-${width}`);
    }
    check(`${name}: nothing sideways, cut, broken, small or faint at fourteen sizes`, found, []);
    // Left open, its talk would ask for new comments while the next case changes the game under it, and be refused.
    await page.goto('about:blank');
    check(`${name}: the tiles of a row`, rows, { 320: 3, 390: 3, 600: 3, 601: 4, 691: 4, 768: 4, 844: 4, 900: 4, 901: 4, 976: 4, 1024: 4, 1152: 5, 1280: 5, 1440: 5 });
  }

  // The first screen, the tab and its mark.
  let page = pages[ROWAN];
  await set(page, ...none, ...main);
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(base + 'village.php');
  const tabs = await page.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top));
  const [gold, twelfth, last, talk] = [await box(page, '.rz-map .rz-next-main'), await box(page, '.rz-places > li', 11), await box(page, '.rz-places > li', 14), await box(page, '.rz-comments')];
  check(`390 x 844: the gold button (${gold}) and the twelfth place (${twelfth}) stand over the tabs (${tabs}); the fifteenth ${last}, the talk ${talk}`, twelfth[1] <= tabs && gold[1] < twelfth[0], true);
  const marked = () => page.$$eval('.rz-tab-current', (all) => all.map((tab) => tab.textContent.trim()));
  check('390: Go is marked when the page opens', await marked(), ['Go']);
  // Feed is a link since maintenance task 97, where Talk stood, so it isn't marked anywhere on this page.
  check('390: the tabs', await page.$$eval('.rz-tabbar a', (all) => all.map((a) => a.getAttribute('href'))), ['#rz-map', 'feed.php', '#rz-character', '#rz-more']);
  await page.evaluate(() => { location.hash = 'rz-talk'; });
  await page.waitForTimeout(150);
  check('390: no tab is marked at the talk, which has none of its own', [await marked(), await page.$eval('.rz-talkplace-head', (h) => { const top = h.getBoundingClientRect().top; return top >= 0 && top < 60; })], [[], true]);
  await page.click('.rz-tabbar a[href="#rz-map"]');
  await page.waitForTimeout(150);
  check('390: Go leads to the map', [await marked(), await page.$eval('#rz-map', (e) => Math.round(e.getBoundingClientRect().top))], [['Go'], 12]);
  check('390: neither the keys nor what a place is for shows', await page.$$eval('.rz-map .rz-key, .rz-place small', (all) => all.filter((e) => e.checkVisibility()).length), 0);
  check('390: the words stand over the talk', (await box(page, '.rz-sight'))[1] <= (await box(page, '.rz-talkplace'))[0], true);
  await page.setViewportSize({ width: 1280, height: 650 });
  await page.goto(base + 'village.php');
  const [wide, fifth] = [await box(page, '.rz-map .rz-next-main'), await box(page, '.rz-places > li', 4)];
  check(`1280 x 650: the gold button (${wide}) and the first row (${fifth}) are whole; the last place ${await box(page, '.rz-places > li', 14)}, the talk ${await box(page, '.rz-comments')}`, fifth[1] <= 650, true);
  check('601 to 1440: the words at the left, the talk at the right', await page.evaluate(() => document.querySelector('.rz-sight').getBoundingClientRect().right < document.querySelector('.rz-talkplace').getBoundingClientRect().left), true);
  await page.focus('.rz-skip');
  await page.keyboard.press('Enter');
  await page.keyboard.press('Tab');
  check('Skip to content leads to the map: the next stop is the forest', await page.evaluate(() => document.activeElement.textContent.includes('The Forest')), true);

  // Every key, pressed: the browser goes where the key's link goes, and stays, since nothing answers it here.
  for (const account of [ROWAN, STAFF]) {
    page = pages[account];
    await page.goto(base + 'village.php');
    let asked = null;
    await page.route('**/*', (route) => { if (!route.request().isNavigationRequest()) return route.continue(); asked = route.request().url(); return route.fulfill({ status: 204 }); });
    const links = await page.$$eval('.rz-map a[accesskey]:not([target])', (all) => all.map((a) => [a.getAttribute('accesskey'), a.href]));
    const missed = [];
    for (const [key, link] of links) {
      asked = null;
      await page.keyboard.press(key);
      for (let n = 0; n < 40 && asked === null; n++) await page.waitForTimeout(10);
      if (asked !== link) missed.push([key, link, asked]);
    }
    await page.unroute('**/*');
    check(`${LOGINS[account][0]}: ${links.length} keys, each goes where its link goes`, [missed, links.length > 20], [[], true]);
    // The help is one of them, in the same tab, since maintenance task 70 (a window of its own until then).
    check(`${LOGINS[account][0]}: ? is a key of the same tab`, links.filter(([key]) => key === '?').map(([, link]) => link.replace(base, '')), ['petition.php?op=faq']);
  }

  // The strip, with an account whose numbers are as long as they get.
  page = pages[ROWAN];
  await set(page, ["UPDATE accounts SET level=14,dragonkills=200,dragonpoints=?,experience=123456,hitpoints=1234,maxhitpoints=1234,gold=1234567,gems=1234,turns=120,name='Bartholomew the Uncommonly Long-Winded' WHERE acctid=4", ['a:200:{' + Array.from({ length: 200 }, (_, n) => `i:${n};s:2:"ff";`).join('') + '}']]);
  const strip = () => page.evaluate(() => {
    const found = [], bar = document.querySelector('.rz-strip');
    const rect = (e) => e.getBoundingClientRect();
    if (document.documentElement.scrollWidth > innerWidth) found.push('sideways');
    const parts = [...bar.querySelectorAll('.rz-strip-img, .rz-strip-id, .rz-phonebar, .rz-strip-count')];
    const apart = (a, b) => a.right <= b.left + 0.5 || b.right <= a.left + 0.5 || a.bottom <= b.top + 0.5 || b.bottom <= a.top + 0.5;
    parts.forEach((a, n) => parts.slice(n + 1).forEach((b) => { if (!apart(rect(a), rect(b))) found.push(`${a.className} on ${b.className}`); }));
    for (const e of parts) if (rect(e).right > innerWidth - 31 || rect(e).left < 31) found.push('out ' + e.className);
    for (const e of bar.querySelectorAll('.rz-phonebar')) {
      const [label, value] = [rect(e.querySelector('.rz-phonebar-label')), rect(e.querySelector('.rz-phonebar-value'))];
      if (label.right > value.left || value.right > rect(e).right + 0.5) found.push('over ' + e.textContent.trim());
    }
    const values = [...bar.querySelectorAll('.rz-phonebar-value')].map((e) => e.textContent);
    if (rect(bar.querySelector('.rz-strip-id')).width < 40) found.push('no name');
    return [found, values, Math.round(rect(bar).height)];
  });
  const long = [], heights = {};
  let numbers = null;
  for (let width = 601; width <= 900; width += width < 700 ? 1 : 10) {
    await page.setViewportSize({ width, height: 700 });
    if (width === 601) await page.goto(base + 'village.php');
    const [found, values, height] = await strip();
    numbers = values;
    heights[width] = height;
    long.push(...found.map((what) => `${width}: ${what}`));
  }
  check('the numbers have six digits on each side', numbers.map((n) => /^\d{4} \/ \d{4}$|^\d{6} \/ \d{6}$/.test(n)), [true, true]);
  check(`601 to 900, six digits: nothing in the strip runs into anything (its height at 601 ${heights[601]}, at 900 ${heights[900]})`, long, []);
  if (pictures) { await page.setViewportSize({ width: 601, height: 300 }); await page.screenshot({ path: `${pictures}/strip-long-601.png` }); }
  await page.goto(base + 'inn.php');
  long.length = 0;
  for (let width = 601; width <= 1151; width += 25) {
    await page.setViewportSize({ width, height: 700 });
    long.push(...(await strip())[0].map((what) => `${width}: ${what}`));
  }
  check('601 to 1151 on a page with a menu: the same', long, []);
  await set(page, ["UPDATE accounts SET level=8,dragonkills=0,dragonpoints='',experience=4980,hitpoints=73,maxhitpoints=96,gold=1457,gems=6,turns=60,name='Yeoman Rowan' WHERE acctid=4", []]);
  await page.goto(base + 'village.php');
  long.length = 0;
  const usual = {};
  for (const width of [601, 610, 620, 640, 660, 700, 768, 900]) {
    await page.setViewportSize({ width, height: 700 });
    const [found, , height] = await strip();
    usual[width] = height;
    long.push(...found.map((what) => `${width}: ${what}`));
  }
  check(`601 to 900, four digits: the same (its heights ${JSON.stringify(usual)})`, [long, usual[768] < 65], [[], true]);
  if (pictures) { await page.setViewportSize({ width: 601, height: 300 }); await page.screenshot({ path: `${pictures}/strip-601.png` }); }

  // The four pages whose titles changed.
  for (const [address, title] of Object.entries({ 'weapons.php': "MightyE's Weaponry", 'mercenarycamp.php': 'Mercenary Camp', 'gypsy.php': 'Ze Gypsy Tent', 'lodge.php': "JCP's Hunter Lodge" })) {
    for (const width of [390, 1280]) {
      await page.setViewportSize({ width, height: 844 });
      await page.goto(base + address);
      check(`${address} at ${width}: its title, and nothing sideways`, [await page.$eval('h1', (h) => h.textContent), await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)], [title, true]);
      await picture(page, `${address.replace('.php', '')}-${width}`);
    }
  }

  // Without scripts: the same page, its links links.
  page = await open(ROWAN, { javaScriptEnabled: false });
  for (const width of [390, 1280]) {
    await page.setViewportSize({ width, height: 844 });
    await page.goto(base + 'village.php');
    await picture(page, `no-scripts-${width}`);
    check(`${width}, no scripts: the map, the words and the talk`, [await page.locator('.rz-places > li').count(), await page.locator('.rz-map .rz-also > li').count(), await page.locator('.rz-sight-line').count(), await page.locator('.rz-comment').count()], [16, 7, 4, 6]);
  }
  await page.click('.rz-place[href^="bank.php"]');
  check('no scripts: a tile opens its place', await page.locator('h1').textContent(), 'Ye Olde Bank');
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
