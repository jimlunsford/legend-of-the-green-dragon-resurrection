// Maintenance task 52: the fight page's keys, its forms sent once and its first screen, in Chromium. Run by fight_page.py,
// which installs the game, stores a fight for the crawl's player and serves it (tap_targets.py's harness); CI has no
// browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node fight-page.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const FIGHT = base + 'forest.php?op=fight';
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const open = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    page.messages = [];
    page.on('console', (m) => { if (/Content Security|Refused to/i.test(m.text())) page.messages.push(m.text()); });
    page.on('pageerror', (e) => page.messages.push(String(e)));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', 'CrawlPlayer');
    await page.fill('input[name=password]', 'Synthetic crawl player password');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': '2' });
    page.sent = [];
    page.on('request', (r) => { if (r.method() === 'POST') page.sent.push([r.url().slice(base.length), new URLSearchParams(r.postData() || '').get('action_token')]); });
    return page;
  };
  // Every POST waits a moment, so that what a second press does shows. A run is counted and never sent: it could end the fight.
  const slowly = (page) => page.route('**/*', async (route) => {
    if (route.request().method() === 'POST') await new Promise((r) => setTimeout(r, 350));
    if (route.request().url().endsWith('op=run')) await route.abort(); else await route.continue();
  });
  const start = async (page) => { await page.goto(FIGHT); page.sent.length = 0; };
  const token = (page, selector) => page.$eval(selector, (b) => b.form.querySelector('input[name=action_token]').value);
  const settle = (page) => page.waitForTimeout(700).then(() => page.waitForLoadState('load'));

  let page = await open();
  await slowly(page);
  for (const [key, selector, address] of [['f', '[data-rz-key="F"]', 'forest.php?op=fight'], ['F', '[data-rz-key="F"]', 'forest.php?op=fight'], ['r', '[data-rz-key="R"]', 'forest.php?op=run'],
    ['1', '[data-rz-key="1"]', 'forest.php?op=specialty']]) {
    await start(page);
    const own = await token(page, selector);
    await page.keyboard.press(key);
    await settle(page);
    check(`${key} presses its button, once, with the button's own token`, page.sent, [[address, own]]);
  }
  for (const [held, name] of [['Alt', 'Alt'], ['Control', 'Ctrl'], ['Meta', 'the Command key']]) {
    await start(page);
    await page.keyboard.down(held);
    await page.keyboard.press('f');
    await page.keyboard.up(held);
    await page.waitForTimeout(150);
    check(`nothing with ${name}`, page.sent, []);
  }
  // An event as a browser sends it with the Command key held, for a browser that gives the page a keypress then.
  await page.evaluate(() => document.dispatchEvent(new KeyboardEvent('keypress', { key: 'f', charCode: 102, metaKey: true, bubbles: true, cancelable: true })));
  await page.waitForTimeout(150);
  check('nothing from a key press that says the Command key is down', page.sent, []);
  await page.evaluate(() => { const i = document.createElement('input'); document.querySelector('.rz-battle').append(i); i.focus(); });
  await page.keyboard.press('f');
  await page.waitForTimeout(150);
  check('nothing while typing, and the letter is typed', [page.sent.length, await page.$eval('.rz-battle > input', (i) => i.value)], [0, 'f']);

  await start(page);
  const cdp = await page.context().newCDPSession(page);
  const down = (autoRepeat) => cdp.send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'f', code: 'KeyF', text: 'f', unmodifiedText: 'f', windowsVirtualKeyCode: 70, autoRepeat });
  await down(false);
  for (let i = 0; i < 40; i++) { await down(true); await page.waitForTimeout(40); }
  check('a key held down presses once, on the page after it too', page.sent.length, 1);
  await cdp.send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'f', code: 'KeyF', windowsVirtualKeyCode: 70 });
  await page.keyboard.press('f');
  await settle(page);
  check('let go and pressed again, it presses again', page.sent.length, 2);

  await start(page);
  await page.dblclick('[data-rz-key="F"]');
  await settle(page);
  check('a double click sends one form', page.sent.map((s) => s[0]), ['forest.php?op=fight']);
  await start(page);
  await page.evaluate(() => { document.querySelector('[data-rz-key="F"]').click(); document.querySelector('[data-rz-key="R"]').click(); document.querySelector('[data-rz-key="1"]').click(); });
  await settle(page);
  check('a second button while the next page loads sends nothing', page.sent.map((s) => s[0]), ['forest.php?op=fight']);
  await page.goBack();
  page.sent.length = 0;
  await page.click('[data-rz-key="F"]');
  await settle(page);
  check('a page the browser goes Back to has buttons that work', page.sent.map((s) => s[0]), ['forest.php?op=fight']);
  // A page brought back whole (the back/forward cache) says so with this event.
  await start(page);
  check('a page brought back whole sends its form once more', await page.evaluate(() => {
    // After behaviors.js has seen it, each submit is counted when it let it through, and stopped here.
    const form = document.querySelector('[data-rz-key="F"]').form, press = () => form.querySelector('button').click();
    let passed = 0;
    window.addEventListener('submit', (e) => { if (!e.defaultPrevented) passed++; e.preventDefault(); });
    press(); press();
    const first = passed;
    window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
    press(); press();
    return [first, passed];
  }), [1, 2]);
  check('the badges show above a phone', await page.$$eval('.rz-battle .rz-key', (all) => all.map((k) => [k.textContent, k.getClientRects().length > 0]).slice(0, 3)), [['F', true], ['R', true], ['1', true]]);

  // The first screen, after a round of two lines: no ability, no line but the two hits.
  const twoLines = async (p) => { for (let i = 0; i < 40; i++) { await Promise.all([p.waitForNavigation(), p.click('.rz-fightbar button')]); if ((await p.$$('.rz-battle-line')).length === 2) return; } throw new Error('never two lines'); };
  const box = (p, selector) => p.$eval(selector, (e) => { const r = e.getBoundingClientRect(); return [Math.round(r.top), Math.round(r.bottom)]; });
  await page.unroute('**/*');
  await page.goto(FIGHT);
  await twoLines(page);
  let [cards, bar, lines] = [await box(page, '.rz-fighters'), await box(page, '.rz-fightbar'), await box(page, '.rz-battle-log')];
  check(`1280 x 650: the cards ${cards}, the bar ${bar} and the lines ${lines} all show`, [cards[0] >= 0, cards[1] <= bar[0], bar[1] <= lines[0], lines[1] <= 650], [true, true, true, true]);
  const wide = (p) => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  check('1280: nothing scrolls sideways', await wide(page), true);
  check('no message from the Content Security Policy, no error', page.messages, []);
  await page.context().close();

  for (const javaScriptEnabled of [true, false]) {
    const label = javaScriptEnabled ? '390 x 844' : '390 x 844, scripts off';
    page = await open({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, javaScriptEnabled });
    await page.goto(FIGHT);
    await twoLines(page);
    [cards, bar, lines] = [await box(page, '.rz-fighters'), await box(page, '.rz-fightbar'), await box(page, '.rz-battle-log')];
    const tabs = await box(page, '.rz-tabbar');
    check(`${label}: the lines ${lines} end above the bar ${bar}, which stands over the tabs ${tabs}`, [cards[1] <= lines[0], lines[1] <= bar[0], bar[1] === tabs[0], tabs[1]], [true, true, true, 844]);
    check(`${label}: nothing scrolls sideways`, await wide(page), true);
    check(`${label}: no key badge shows`, await page.$$eval('.rz-battle .rz-key', (all) => all.filter((k) => k.getClientRects().length > 0).length), 0);
    // Nothing ends under the bar: at the page's end the footer stops above it.
    await page.evaluate(() => scrollTo(0, document.body.scrollHeight));
    check(`${label}: the footer ends above the bar`, (await box(page, '.rz-footer'))[1] <= (await box(page, '.rz-fightbar'))[0], true);
    await page.setViewportSize({ width: 390, height: 470 });
    check(`${label.replace('844', '470')}: the bar stands in the page`, await page.$eval('.rz-fightbar', (e) => getComputedStyle(e).position), 'static');
    check(`${label}: no message`, page.messages, []);
    if (javaScriptEnabled) {
      await page.setViewportSize({ width: 390, height: 844 });
      await slowly(page);
      await start(page);
      const spot = await page.$eval('.rz-fightbar button', (e) => { const r = e.getBoundingClientRect(); return [r.x + r.width / 2, r.y + r.height / 2]; });
      await page.touchscreen.tap(...spot);
      await page.touchscreen.tap(...spot);
      await settle(page);
      check('a double tap sends one form', page.sent.map((s) => s[0]), ['forest.php?op=fight']);
    }
    await page.context().close();
  }
  // Maintenance task 89: with a module that gives gold as each page ends, the first press of every kind of round.
  for (const javaScriptEnabled of [false, true]) {
    const label = 'with a gift as the page ends, 390 x 844' + (javaScriptEnabled ? '' : ', scripts off');
    page = await open({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, javaScriptEnabled });
    const ready = async (kind) => { await page.goto(base + 'runmodule.php?module=crawlgold&kind=' + kind); };
    // The first press on this page: a tap on the button of the form with these values, and what is asked of it and of the next page.
    const first = async (what, address, values = {}, asked = { round: true }) => {
      const wanted = { expired: false, small: false, ...asked };
      const at = await page.$$eval('main form', (forms, [address, values]) => forms.findIndex((form) => form.getAttribute('action').startsWith(address)
        && Object.entries(values).every(([name, value]) => [...form.querySelectorAll('input,button')].some((field) => field.name === name && field.value === value))
        && (Object.keys(values).length > 0 || !form.querySelector('[name=rounds]'))), [address, values]);
      const button = at < 0 ? null : await (await page.$$('main form'))[at].$('button');
      if (!button) { check(`${label}: ${what}`, 'no such button', wanted); return; }
      await button.scrollIntoViewIfNeeded();
      const small = await button.evaluate((b) => { const r = b.getBoundingClientRect(); return r.width < 44 || r.height < 44 || r.left < 0 || r.right > innerWidth; });
      await Promise.all([page.waitForNavigation(), button.tap()]);
      const found = { small, ...await page.$eval('main', (m) => ({ expired: /has expired/.test(m.textContent), round: !!m.querySelector('.rz-battle-round') })) };
      check(`${label}: ${what}`, Object.fromEntries(Object.keys(wanted).map((name) => [name, found[name]])), wanted);
    };
    const road = 'runmodule.php?module=cities&op=';
    for (const [kind, at, fight] of [['forest', 'forest.php?op=fight', 'forest.php?op=fight'], ['road', road + 'fight', road + 'fight']]) {
      for (const rounds of ['', 'five', 'ten', 'full']) {
        await ready(kind);
        await page.goto(base + at);
        await first(`${kind}, ${rounds === '' ? 'Fight' : 'rounds ' + rounds}`, fight, rounds === '' ? {} : { rounds });
      }
      await ready(kind);
      await page.goto(base + at);
      // Away, or not: either is an answer to the press.
      await first(`${kind}, Run`, fight.replace('fight', 'run'), {}, {});
    }
    await ready('targets');
    await page.goto(FIGHT);
    await first('forest, a target', 'forest.php?op=newtarget', { target: '1' }, { round: false });
    check(`${label}: the target is the other one`, await page.$$eval('.rz-fighter-foe .rz-fighter-mark', (all) => all.map((m) => m.textContent)), ['Your target']);
    for (const rounds of ['', 'five', 'ten', 'full']) {
      await ready('master');
      await page.goto(base + 'train.php');
      // The master may strike first, or not.
      await first(`the challenge before ${rounds === '' ? 'Fight' : 'rounds ' + rounds}`, 'train.php?op=challenge', {}, {});
      await page.goto(base + 'train.php?op=fight');
      await first(`a master, ${rounds === '' ? 'Fight' : 'rounds ' + rounds}`, 'train.php?op=fight', rounds === '' ? {} : { rounds });
    }
    await ready('player');
    await page.goto(base + 'pvp.php');
    // They may see you coming, or not.
    await first('a player, the attack', 'pvp.php?act=attack', {}, {});
    check(`${label}: the attack begins a fight`, (await page.$$('.rz-battle .rz-fightbar')).length, 1);
    await first('a player, Fight from the page of a round', 'pvp.php?op=fight');
    await page.goto(base + 'pvp.php');
    await first('a player, Fight from the page of the fight', 'pvp.php?op=fight');
    // To the end, the page says who won.
    for (const auto of ['five', 'ten', 'full']) await first(`a player, rounds ${auto}`, 'pvp.php?op=fight&auto=' + auto, {}, auto === 'full' ? {} : { round: true });
    await ready('off');
    check(`${label}: no message`, page.messages, []);
    await page.context().close();
  }
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(steps));
})().catch((e) => { console.error(e); process.exit(1); });
