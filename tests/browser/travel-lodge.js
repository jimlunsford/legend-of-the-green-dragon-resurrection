// Maintenance task 66: travel, the gypsy, the lodge and the hats in Chromium. Run by travel_lodge.py, which installs the game,
// makes the players and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test
// may skip in CI").  node travel-lodge.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_TRAVEL_PICTURES;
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
  // The player as the drawings have them: Level 8, 60 turns, 1,457 gold, no hat, no point, no journey, in the capital.
  const calm = [
    ["UPDATE accounts SET gold=1457,gems=6,turns=60,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,weapon='Broadsword',weapondmg=8,weaponvalue=2400,armor='Chain Mail',armordef=8,armorvalue=2400,hashorse=1,donation=0,donationspent=0,superuser=0,location='Degolburg',specialinc='',badguy='',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=4", []],
    pref('haberdasher', 'hatgold', 0), pref('haberdasher', 'hatsize', 0), pref('cities', 'traveltoday', 0), pref('cities', 'paidcost', 0), pref('cities', 'destination', ''), pref('cities', 'homecity', 'Romar'),
    ['UPDATE accounts SET referer=4,refererawarded=0,level=1 WHERE acctid=8', []], ['UPDATE accounts SET referer=4,refererawarded=0,level=4 WHERE acctid=9', []],
    ['UPDATE accounts SET referer=4,refererawarded=1,level=9 WHERE acctid=10', []],
  ];
  const at = (location) => ['UPDATE accounts SET location=? WHERE acctid=4', [location]];
  const gold = (amount) => ['UPDATE accounts SET gold=? WHERE acctid=4', [amount]];
  const hat = [pref('haberdasher', 'hatgold', 1200), pref('haberdasher', 'hatsize', 2)];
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
      // A long link scrolls inside the box it is copied from, as any text box's words do.
      if (shown(e) && !e.closest('select, svg, input[readonly]') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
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
      // A link written out wraps where it must.
      if (!shown(texts.currentNode.parentElement) || word[0].includes('//')) continue;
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
  const typed = (amount) => async (page) => page.fill('#rz-hat', amount);
  const HATS = 'runmodule.php?module=haberdasher';
  const ROAD = 'runmodule.php?module=cities&op=travel';
  const pay = press('.rz-next-form button');
  const buy = press('.rz-bet button');
  const cases = {
    'gypsy': [go('gypsy.php')],
    'gypsy-short': [go('gypsy.php'), [gold(100)]],
    'trance': [then(go('gypsy.php'), pay)],
    'door': [go('lodge.php')],
    'points-none': [go('lodge.php?op=points')],
    'points-member': [go('lodge.php?op=points'), [['UPDATE accounts SET donation=100,donationspent=25 WHERE acctid=4', []]]],
    'invite-nobody': [go('referral.php'), [['UPDATE accounts SET referer=0 WHERE referer=4', []]]],
    'invite-three': [go('referral.php')],
    'hats-none': [go(HATS)],
    'hats-one': [go(HATS), hat],
    'hats-refused': [then(go(HATS), typed('999'), buy)],
    'hats-word': [then(go(HATS), typed('cap'), buy)],
    'hats-bought': [then(go(HATS), buy)],
    'hats-improved': [then(go(HATS), buy), hat],
    'hats-poor': [go(HATS), [gold(100)]],
    'hats-list': [go(HATS + '&op=listing'), hat],
    'travel-capital': [go(ROAD)],
    'travel-romar': [go(ROAD), [at('Romar')]],
    'travel-no-free': [go(ROAD), [at('Romar'), pref('cities', 'traveltoday', 3)]],
    'travel-nothing': [go(ROAD), [at('Romar'), pref('cities', 'traveltoday', 3), ['UPDATE accounts SET turns=0 WHERE acctid=4', []]]],
    'travel-staff': [go(ROAD), [at('Romar'), ['UPDATE accounts SET superuser=64 WHERE acctid=4', []]]],
    'travel-journey': [go(ROAD), [at('Romar'), pref('cities', 'paidcost', 1), pref('cities', 'destination', 'Qexelcrag')]],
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
    check(`${name}: nothing sideways, cut, broken, small or faint at twelve sizes`, found, []);
  }

  // The first screens: what has to be whole over the tabs at 390 x 844, and over the fold at 1280 x 650.
  const span = async (locator) => { const r = await locator.boundingBox(); return [Math.round(r.y), Math.round(r.y + r.height)]; };
  // The story's first paragraph: its text before the first line break.
  const paragraph = (page) => page.$eval('.rz-shop-story', (e) => {
    const range = document.createRange();
    range.setStart(e, 0);
    range.setEndBefore(e.querySelector('br'));
    const rects = [...range.getClientRects()].filter((r) => r.height > 0);
    return [Math.round(Math.min(...rects.map((r) => r.top)) + scrollY), Math.round(Math.max(...rects.map((r) => r.bottom)) + scrollY)];
  });
  const screens = [
    ['gypsy', 'gypsy.php', async (page) => [await span(page.locator('.rz-next-form button')), await paragraph(page)]],
    ['door', 'lodge.php', async (page) => [await span(page.locator('.rz-lead')), await span(page.locator('.rz-howto li').nth(0)), await span(page.locator('.rz-howto li').nth(1))]],
    ['invite', 'referral.php', async (page) => [await span(page.locator('.rz-copy input')), await span(page.locator('.rz-copy-hint'))]],
    ['hats', HATS, async (page) => [await span(page.locator('#rz-hat')), await span(page.locator('.rz-bet button')), await span(page.locator('.rz-hats-top li').first())]],
    ['travel', ROAD, async (page) => [await span(page.locator('.rz-roads li').nth(0)), await span(page.locator('.rz-roads li').nth(1)), await span(page.locator('.rz-roads li').nth(2))], [at('Romar')]],
  ];
  for (const [name, address, measure, queries = []] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(rowan, ...calm, ...queries);
      await rowan.setViewportSize({ width, height });
      await rowan.goto(base + address);
      const edge = width === 390 ? await rowan.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
      const parts = await measure(rowan);
      check(`${name} at ${width} x ${height}: ${parts.map((p) => p.join(' to ')).join(', ')}, whole over ${edge}`, parts.every(([, bottom]) => bottom <= edge), true);
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // "The Whole List": its key badge a space before its words, and none on a phone (maintenance task 66b).
  for (const [width, height, wanted] of [[390, 844, 'no badge'], [1280, 650, 'a space']]) {
    await set(rowan, ...calm);
    await rowan.setViewportSize({ width, height });
    await rowan.goto(base + HATS);
    const found = await rowan.$eval('.rz-hats-top ~ .rz-also a, .rz-people-note ~ .rz-also a', (link) => {
      const [badge, words] = [link.querySelector('.rz-key'), link.querySelector('span:not(.rz-key)')];
      if (!badge || !badge.checkVisibility()) return 'no badge';
      return words.getBoundingClientRect().left - badge.getBoundingClientRect().right >= 7 ? 'a space' : 'no space';
    });
    check(`the hats at ${width}: The Whole List has ${wanted}`, found, wanted);
  }

  // The keys of the three presses, with scripts: the gypsy's P, the hats' B and a village's own.
  await set(rowan, ...calm);
  await rowan.setViewportSize({ width: 1280, height: 650 });
  await rowan.goto(base + 'gypsy.php');
  await Promise.all([rowan.waitForNavigation(), rowan.keyboard.press('p')]);
  check('the gypsy: P talks to the dead', await rowan.locator('h1').textContent(), 'In a Deep Trance');
  await set(rowan, ...calm);
  await rowan.goto(base + HATS);
  await Promise.all([rowan.waitForNavigation(), rowan.keyboard.press('b')]);
  check('the hats: B buys', await rowan.locator('.rz-answer h2').textContent(), 'A Size 1 Hat');
  await set(rowan, ...calm, at('Romar'));
  await rowan.goto(base + ROAD);
  const key = await rowan.locator('.rz-roads button').first().getAttribute('data-rz-key');
  await Promise.all([rowan.waitForNavigation(), rowan.keyboard.press(key.toLowerCase())]);
  check(`travel: ${key} sets out to the first village`, /village\.php/.test(rowan.url()), true);
  // Two presses on a slow page act once: the button is sent once from the page.
  await set(rowan, ...calm, at('Romar'));
  await rowan.goto(base + ROAD);
  const sent = [];
  rowan.on('request', (r) => { if (r.method() === 'POST' && /op=travel&city=/.test(r.url())) sent.push(r.url()); });
  await rowan.route(/op=travel&city=/, async (route) => { await new Promise((r) => setTimeout(r, 700)); await route.continue(); });
  const first = rowan.locator('.rz-roads button').first();
  await Promise.all([rowan.waitForNavigation(), (async () => { await first.click({ noWaitAfter: true }); await first.click({ noWaitAfter: true, force: true, timeout: 500 }).catch(() => {}); })()]);
  await rowan.unroute(/op=travel&city=/);
  check('travel: a second tap while the page loads sends nothing', sent.length, 1);
  // Last: a second sign-in of the same player ends the first one's session.
  // Without scripts: the presses go through.
  const bare = await open({ javaScriptEnabled: false });
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    for (const [name, address, queries = []] of [['gypsy', 'gypsy.php'], ['door', 'lodge.php'], ['invite', 'referral.php'], ['hats', HATS], ['travel', ROAD, [at('Romar')]]]) {
      await set(rowan, ...calm, ...queries);
      await bare.goto(base + address);
      if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true });
    }
    await set(rowan, ...calm);
    await bare.goto(base + 'gypsy.php');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-next-form button')]);
    check(`gypsy at ${width}, no scripts: one press to the trance`, await bare.locator('h1').textContent(), 'In a Deep Trance');
    await set(rowan, ...calm);
    await bare.goto(base + HATS);
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-bet button')]);
    check(`hats at ${width}, no scripts: a purchase`, await bare.locator('.rz-answer h2').textContent(), 'A Size 1 Hat');
    await set(rowan, ...calm);
    await bare.goto(base + ROAD);
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-roads button >> nth=0')]);
    check(`travel at ${width}, no scripts: one press sets out`, /village\.php/.test(bare.url()), true);
  }

  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
