// Maintenance task 54: the healer's potions, healed, the training yard, a truant, a master beaten and a loss to one, their
// keys and their first screens, in Chromium. Run by healer_and_yard.py, which installs the game, prepares the crawl's three
// accounts and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may
// skip in CI").
// node healer-and-yard.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const HEALER = base + 'healer.php', YARD = base + 'train.php';
const PLAYERS = { 1: ['CrawlAdmin', 'Synthetic crawl admin password'], 2: ['CrawlPlayer', 'Synthetic crawl player password'], 3: ['CrawlDead', 'Synthetic crawl player password'] };
const PHONE = { width: 390, height: 844 }, DESK = { width: 1280, height: 650 };
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const open = async (account, options = {}) => {
    const context = await browser.newContext({ viewport: DESK, ...options });
    const page = await context.newPage();
    page.messages = [];
    page.on('console', (m) => { if (/Content Security|Refused to/i.test(m.text())) page.messages.push(m.text()); });
    page.on('pageerror', (e) => page.messages.push(String(e)));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', PLAYERS[account][0]);
    await page.fill('input[name=password]', PLAYERS[account][1]);
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': String(account) });
    page.sent = [];
    page.on('request', (r) => {
      if (r.method() === 'POST') page.sent.push([r.url().slice(base.length), new URLSearchParams(r.postData() || '').get('action_token')]);
    });
    return page;
  };
  const shown = (page) => page.evaluate(() => location.href.slice(location.origin.length + 1).replace(/[?&]c=[0-9-]+$/, ''));
  // With a hold, a form that is sent is counted and goes nowhere: the page stays as it is.
  const hold = (page) => page.route('**/*', (route) => route.request().method() === 'POST' ? route.fulfill({ status: 204 }) : route.continue());
  const token = (page, key) => page.$eval(`[data-rz-key="${key}"]`, (b) => b.form.querySelector('input[name=action_token]').value);
  const settle = (page) => page.waitForTimeout(250);
  const box = (page, selector) => page.$eval(selector, (e) => { const r = e.getBoundingClientRect(); return [Math.round(r.top + scrollY), Math.round(r.bottom + scrollY)]; });
  const last = (page, selector) => page.$$eval(selector, (all) => Math.max(...all.map((e) => Math.round(e.getBoundingClientRect().bottom + scrollY))));
  const heading = (page) => page.$eval('.rz-answer h2', (h) => h.textContent);
  const buttons = (page) => page.$$eval('.rz-next-ways .rz-two b', (all) => all.map((b) => b.textContent));
  // Every visible button and link of the story, that is less than 44px high or wide, and the key badges that show.
  const small = (page) => page.$$eval('.rz-content button, .rz-content a', (all) => all.filter((e) => e.getClientRects().length > 0 && (e.offsetWidth < 44 || e.offsetHeight < 44)).map((e) => e.textContent));
  const badges = (page) => page.$$eval('.rz-content .rz-key', (all) => all.filter((k) => k.getClientRects().length > 0).length);
  // The widths at which the page scrolls sideways.
  const sideways = async (page) => {
    const found = [];
    for (const width of [320, 390, 600, 601, 768, 900, 901, 1024, 1152, 1280, 1440]) {
      await page.setViewportSize({ width, height: 800 });
      if (!(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))) found.push(width);
    }
    return found;
  };
  // Where the menu stands: under the story, or over it or beside it.
  const menu = async (page) => {
    const found = {};
    for (const width of [390, 600, 601, 768, 900, 901, 1280]) {
      await page.setViewportSize({ width, height: 800 });
      found[width] = (await box(page, '#rz-nav'))[0] >= (await box(page, '#rz-content'))[1];
    }
    return found;
  };
  const UNDER = { 390: true, 600: true, 601: true, 768: true, 900: true, 901: false, 1280: false }, OVER = { 390: false, 600: false, 601: false, 768: false, 900: false, 901: false, 1280: false };
  // What has to show on the first screen: at 1280 whole, at 390 above the tabs.
  const first = async (page, where, selector) => {
    await page.setViewportSize(DESK);
    const wide = await last(page, selector);
    check(`1280 x 650, ${where}: ends at ${wide}`, wide <= DESK.height, true);
    await page.setViewportSize(PHONE);
    const [phone, tabs] = [await last(page, selector), await box(page, '.rz-tabbar')];
    check(`390 x 844, ${where}: ends at ${phone}, the tabs begin at ${tabs[0]}`, phone <= tabs[0], true);
    check(`390, ${where}: every button and link is 44px or more, no key badge shows`, [await small(page), await badges(page)], [[], 0]);
  };
  // A key presses its button, once, with the button's own address and token.
  const presses = async (page, where, key, address) => {
    page.sent.length = 0;
    const own = await token(page, key.toUpperCase());
    await page.keyboard.press(key);
    await settle(page);
    check(`${where}: ${key} presses its button, once, with the button's own token`, page.sent, [[address, own]]);
  };
  // The same, and the page it gives.
  const goes = async (page, key) => { await Promise.all([page.waitForNavigation(), page.keyboard.press(key)]); };
  const follows = async (page, where, key, address) => {
    await page.setViewportSize(DESK);
    await page.keyboard.press(key);
    await page.waitForNavigation({ timeout: 3000 }).catch(() => {});
    check(`${where}: ${key} leads to ${address}`, await shown(page), address);
  };
  const toTheEnd = async (page) => {
    for (let i = 0; i < 80 && !(await page.$('.rz-answer')); i++) await Promise.all([page.waitForNavigation(), page.$eval('.rz-fightbar button', (b) => b.click())]);
  };

  // With scripts off a potion is a press of its button all the same.
  let page = await open(1, { javaScriptEnabled: false, viewport: PHONE });
  await page.goto(HEALER);
  await Promise.all([page.waitForNavigation(), page.click('button[data-rz-key="1"]')]);
  check('scripts off: the 10% potion heals', [page.sent.map((s) => s[0]), await heading(page), page.messages], [['healer.php?op=buy&pct=10'], 'You Are Healed', []]);
  await page.context().close();

  // The healer's page.
  page = await open(1);
  await hold(page);
  const potions = await (async () => { await page.goto(HEALER); return buttons(page); })();
  check('the healer: Complete Healing, nine more and the companion', [potions.length, /^Complete Healing, [\d,]+ Gold$/.test(potions[0]), potions.slice(1, 10).every((b) => /^\+\d+ HP$/.test(b)), potions[10]], [11, true, true, 'Mortimer teh javelin man']);
  for (const [key, pct] of [['c', 100], ['C', 100], ['9', 90], ['8', 80], ['7', 70], ['6', 60], ['5', 50], ['4', 40], ['3', 30], ['2', 20], ['1', 10]]) { await page.goto(HEALER); await presses(page, 'the healer', key, `healer.php?op=buy&pct=${pct}`); }
  await page.goto(HEALER);
  page.sent.length = 0;
  await page.evaluate(() => { document.querySelector('[data-rz-key="5"]').click(); document.querySelector('[data-rz-key="C"]').click(); });
  await settle(page);
  check('the healer: a second potion while the next page loads sends nothing', page.sent.map((s) => s[0]), ['healer.php?op=buy&pct=50']);
  await page.goto(HEALER);
  page.sent.length = 0;
  await page.dblclick('form[action*="op=companion"] button');
  await settle(page);
  check("the healer: a double click on the companion's sends one form", page.sent.map((s) => s[0]), ['healer.php?op=companion&name=Mortimer']);
  await page.goto(HEALER);
  await first(page, 'every potion', '.rz-next-three button');
  check('the healer: the menu stands over the story, or beside it', await menu(page), OVER);
  check('the healer: nothing scrolls sideways at any width', await sideways(page), []);
  await follows(page, 'the healer', 'f', 'forest.php');
  await page.goto(HEALER);
  await follows(page, 'the healer', 'v', 'village.php');

  // Healed: a companion, half of it, all of it, and the next search.
  await page.unroute('**/*');
  await page.goto(HEALER);
  await Promise.all([page.waitForNavigation(), page.click('form[action*="op=companion"] button')]);
  check("healed: the companion's answer, and the ten potions again", [await heading(page), (await buttons(page)).length], ['Mortimer teh javelin man Is Healed', 10]);
  await goes(page, '5');
  check('healed: a potion that leaves some, and what is left to sell', [await heading(page), (await buttons(page))[0].startsWith('Complete Healing, ')], ['You Are Healed', true]);
  await first(page, 'half healed, Complete Healing', '.rz-next-three .rz-next-main button');
  await page.setViewportSize(DESK);
  await goes(page, 'c');
  check('healed: whole, and the searches', [await heading(page), await buttons(page)], ['You Are Healed', ['Look for Something to Kill', 'Go Slumming', 'Go Thrillseeking']]);
  check('healed: the menu stands under the story at 900 and below', await menu(page), UNDER);
  await page.setViewportSize(DESK);
  const search = await box(page, '.rz-next-main');
  check(`1280 x 650, healed: Look for Something to Kill ${search} is whole`, search[1] <= DESK.height, true);
  await page.setViewportSize(PHONE);
  const [three, tabs] = [await box(page, '.rz-next-ways'), await box(page, '.rz-tabbar')];
  check(`390 x 844, healed: the three searches ${three} are above the tabs ${tabs}`, [three[1] <= tabs[0], await small(page), await badges(page)], [true, [], 0]);
  check('healed: nothing scrolls sideways at any width', await sideways(page), []);
  await page.setViewportSize(DESK);
  await hold(page);
  await presses(page, 'healed', 'l', 'forest.php?op=search');
  check('the healer and healed: no message, no error', page.messages, []);

  // The yard, too early for the challenge.
  await page.goto(YARD);
  check('the yard: the challenge, plain', await page.$$eval('.rz-daybar button', (all) => all.map((b) => [b.lastChild.textContent, b.className])), [['Challenge Now Anyway', 'button rz-button-big']]);
  await presses(page, 'the yard', 'm', 'train.php?op=challenge');
  await page.goto(YARD);
  page.sent.length = 0;
  await page.dblclick('[data-rz-key="M"]');
  await settle(page);
  check('the yard: a double click sends one form', page.sent.map((s) => s[0]), ['train.php?op=challenge']);
  await page.goto(YARD);
  await first(page, 'the challenge', '.rz-daybar button');
  check('the yard: nothing scrolls sideways at any width', await sideways(page), []);
  await page.unroute('**/*');
  await page.setViewportSize(DESK);
  await goes(page, 'm');
  check('too early: its heading, and the way on', [await heading(page), await buttons(page)], ['You Are Disarmed', ['Go to the Forest']]);
  await first(page, 'too early, the gold button', '.rz-next-main');
  check('too early: nothing scrolls sideways at any width', await sideways(page), []);
  await follows(page, 'too early', 'f', 'forest.php');
  check('the yard: no message, no error', page.messages, []);
  await page.context().close();

  // A master beaten, and the next one at once.
  page = await open(2);
  await page.goto(YARD);
  check('the yard, ready: the challenge, gold', await page.$$eval('.rz-daybar button', (all) => all.map((b) => [b.lastChild.textContent, b.className])), [['Challenge Master', 'button rz-button-primary rz-button-big']]);
  await goes(page, 'm');
  await toTheEnd(page);
  check('a master beaten: its heading, and the ways on', [await heading(page), await buttons(page)], ['You Are Level 9!', ['Challenge Master', 'Go to the Forest']]);
  await first(page, 'a master beaten, the gold button', '.rz-next-main button');
  check('390, a master beaten: your own card does not show', await page.$$eval('.rz-fighter', (all) => all.map((e) => e.getClientRects().length > 0)), [false, true]);
  check('a master beaten: nothing scrolls sideways at any width', await sideways(page), []);
  await page.setViewportSize(DESK);
  const own = await token(page, 'M');
  page.sent.length = 0;
  await goes(page, 'm');
  check('a master beaten: one press of m challenges the next', page.sent, [['train.php?op=challenge', own]]);
  await toTheEnd(page);
  check('the next one beaten: its heading, and the way on', [await heading(page), await buttons(page)], ['You Are Level 10!', ['Go to the Forest']]);
  await first(page, 'the next one beaten, the gold button', '.rz-next-main');
  await follows(page, 'the next one beaten', 'f', 'forest.php');
  check('a master beaten: no message, no error', page.messages, []);
  await page.context().close();
  page = await open(2, { javaScriptEnabled: false, viewport: PHONE });
  await page.goto(YARD);
  await Promise.all([page.waitForNavigation(), page.click('button[data-rz-key="M"]')]);
  check('scripts off: the challenge', [page.sent.map((s) => s[0]), await heading(page), page.messages], [['train.php?op=challenge'], 'You Are Disarmed', []]);
  await page.context().close();

  // A truant, whom the village leads to his master, and his loss.
  page = await open(3);
  await page.goto(base + 'village.php');
  check('a truant: the village leads to his master', await shown(page), 'train.php?op=autochallenge');
  check('a truant: one way on, and no way back', [await buttons(page), await page.$$eval('main a', (all) => all.length)], [['Fight Your Master'], 0]);
  await hold(page);
  await presses(page, 'a truant', 'f', 'train.php?op=autochallenge');
  await page.unroute('**/*');
  await page.goto(base + 'train.php?op=autochallenge');
  await first(page, 'a truant, the gold button', '.rz-next-main button');
  check('a truant: nothing scrolls sideways at any width', await sideways(page), []);
  await page.setViewportSize(DESK);
  await goes(page, 'f');
  await toTheEnd(page);
  check('a loss: its heading, and the way on', [await heading(page), await page.$$eval('.rz-answer-lost', (all) => all.length), await buttons(page)], ['You Have Been Defeated by Ceiloth!', 1, ['Go to the Forest']]);
  await first(page, 'a loss, the gold button', '.rz-next-main');
  check('390, a loss: your own card does not show, the master has his', await page.$$eval('.rz-fighter', (all) => all.map((e) => e.getClientRects().length > 0)), [false, true]);
  check('a loss: nothing scrolls sideways at any width', await sideways(page), []);
  await follows(page, 'a loss', 'f', 'forest.php');
  check('a truant and a loss: no message, no error', page.messages, []);
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(steps));
})().catch((e) => { console.error(e); process.exit(1); });
