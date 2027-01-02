// Maintenance task 73: Preferences in Chromium. Run by preferences.py, which installs the game, makes the player and serves it
// (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node preferences.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_PREFERENCES_PICTURES;
const ROWAN = 4;
const LOGIN = ['CrawlRowan', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1152, 800], [1280, 650], [1440, 900], [844, 390]];
const PAGE = 'prefs.php';
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const visit = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    // A refused part answers with its status, which the browser notes; nothing else may be said.
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of (400|409|429|500)/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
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
  const account = (change, ...values) => ['UPDATE accounts SET ' + change + ' WHERE acctid=4', values];
  const setting = (name, value) => ['INSERT INTO settings (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [name, String(value)]];
  const stored = (prefs) => account('prefs=?', `a:${Object.keys(prefs).length}:{${Object.entries(prefs).map(([k, v]) => `s:${k.length}:"${k}";s:${Buffer.byteLength(v)}:"${v}";`).join('')}}`);
  // The drawings' player: level 8, 1 dragon kill, 1,457 gold, and nothing set.
  const calm = [
    account("gold=1457,gems=6,turns=60,hitpoints=73,maxhitpoints=96,alive=1,experience=5075,attack=16,defense=16,weapon='Broadsword',armor='Chain Mail',hashorse=1,level=8,dragonkills=1,dragonpoints='a:1:{i:0;s:2:\"ff\";}',superuser=0,location='Degolburg',race='Human',specialty='MP',specialinc='',badguy='',bufflist='a:0:{}',companions='a:0:{}',name='Yeoman Rowan',title='Yeoman',ctitle='',bio='I came for the gold.',biotime='2026-01-02 03:04:05',emailaddress='rowan@example.invalid',emailverified=''"),
    stored({ ihavenocheer: '0' }), setting('account_mail', 0), setting('serverlanguages', 'en,English'), setting('selfdelete', 1),
    ["UPDATE modules SET active=0 WHERE modulename='crawlarena'", []], ['DELETE FROM faillog', []], ['DELETE FROM account_mail_log', []], ['DELETE FROM account_tokens', []],
    setting('signin_fail_pair', 1000),
  ];
  const picture = async (page, name) => {
    if (!pictures) return;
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
      // A long address scrolls inside the box it is typed in, as any text box's words do.
      if (shown(e) && !e.closest('select, svg, input, textarea') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
    }
    // A box to tick or a row to pick is as large as its label, the whole of which presses it.
    if (width <= 600) for (const e of main.querySelectorAll('a, button, summary, input:not([type=hidden]), select, textarea')) {
      const target = e.matches('[type=checkbox], [type=radio]') ? e.closest('label') : e;
      const rects = [...target.getClientRects()], w = Math.max(...rects.map((r) => r.width)), h = Math.max(...rects.map((r) => r.height));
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
      // An address, or a name, that is longer than any line has to break somewhere.
      if (!shown(parent) || parent.closest('select, option, textarea') || word[0].length > 24) continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, width);

  const rowan = await open();
  const center = async (page, selector) => page.locator(selector).first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
  const press = (selector) => async (page) => { await center(page, selector); await Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]); };
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const go = (page) => page.goto(base + PAGE);
  // A part is opened by its line, as a player does.
  const part = (name) => async (page) => { if (!await page.locator(`#rz-prefs-${name}`).evaluate((e) => e.open)) { await center(page, `#rz-prefs-${name} > summary`); await page.click(`#rz-prefs-${name} > summary`); } };
  const fill = (values) => async (page) => { for (const [name, value] of Object.entries(values)) await page.fill(`[name=${name}]`, value); };
  const save = (name) => press(`#rz-prefs-${name} button[type=submit]`);
  // A player's words are on Edit Your Page since maintenance task 98 (player-page.js plays it); About You leads there.
  const edit = press('#rz-prefs-about a.button'), store = press('.rz-editpage .rz-daybar button');
  const everything = async (page) => { for (const name of await page.$$eval('.rz-prefs-part', (all) => all.map((e) => e.id.replace('rz-prefs-', '')))) await part(name)(page); };
  const passwords = (current) => fill({ currentpassword: current, pass1: 'A new synthetic one', pass2: 'A new synthetic one' });
  const refusedPassword = then(go, part('password'), passwords('Not the synthetic one'), save('password'));
  const address = 'a'.repeat(60) + '@' + 'b'.repeat(59) + '.example';
  const on = [setting('account_mail', 1)];
  const long = account('name=?,title=?,ctitle=?', 'Wwwwwwwwwwwwwwwwwwwwwwwww', '', '');

  const cases = {
    'page': [go],
    'all': [then(go, everything)],
    'about': [go], 'talk': [then(go, part('talk'))], 'mail': [then(go, part('mail'))], 'email': [then(go, part('email'))], 'password': [then(go, part('password'))],
    'language': [then(go, part('language'))], 'delete': [then(go, part('delete'))],
    'all-staff-mail-languages': [then(go, everything), [...on, account('superuser=16'), setting('serverlanguages', 'en,English,de,Deutsch,fr,Français'), stored({ timestamp: '1', emailonmail: '1', systemmail: '1', tabconfig: '0', language: 'de' })]],
    'email-verified': [then(go, part('email')), [...on, account('emailverified=emailaddress')]],
    'long': [then(go, everything), [...on, long, account('emailaddress=?', address), account('bio=?', 'W'.repeat(255)), stored({ timestamp: '1', timeformat: '[l jS F Y h:i:sa]' })]],
    'module': [then(go, part('module-0')), [["UPDATE modules SET active=1 WHERE modulename='crawlarena'", []]]],
    'blocked': [then(go, edit), [account("bio='`iBlocked for inappropriate usage`i',biotime='9999-12-31 23:59:59'")]],
    'dead': [go, [account('alive=0,hitpoints=0')]],
    'about-saved': [then(go, edit, fill({ words: 'I came for the gold and the glory.' }), store)],
    'talk-saved': [then(go, part('talk'), fill({ timeoffset: '-5' }), save('talk'))],
    'about-refused': [then(go, edit, fill({ words: 'x'.repeat(258) }), store)],
    'talk-refused': [then(go, part('talk'), fill({ timeoffset: 'soon' }), save('talk'))],
    'password-refused': [refusedPassword],
    'password-held': [refusedPassword, [setting('signin_fail_pair', 1), ["INSERT INTO faillog (date,post,ip,acctid,id) SELECT NOW(),'invalid_credentials','127.0.0.1',0,SUBSTR(SHA2('signin:crawlrowan',256),1,32)", []]]],
    'email-refused': [then(go, part('email'), fill({ newemail: address, emailpassword: 'Not the synthetic one' }), save('email')), [account('emailverified=emailaddress')]],
    'question': [then(go, part('delete'), press('#rz-prefs-delete button'))],
    'question-open': [then(go, part('delete'), press('#rz-prefs-delete button'), async (page) => { await center(page, '.rz-prefs-exactly summary'); await page.click('.rz-prefs-exactly summary'); }), [long]],
  };
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(rowan, ...calm, ...queries);
    await rowan.setViewportSize({ width: 1280, height: 650 });
    await reach(rowan);
    const found = [];
    for (const [width, height] of SIZES) {
      await rowan.setViewportSize({ width, height });
      found.push(...(await wrong(rowan, width)).map((what) => `${width}: ${what}`));
      if ([390, 768, 1024, 1280].includes(width)) await picture(rowan, `${name}-${width}`);
    }
    check(`${name}: nothing sideways, cut, broken, small or faint at twelve sizes`, found, []);
  }

  // The first screens: what is whole over the tabs.
  const rects = async (page, selector, want) => {
    const loc = page.locator(selector);
    const found = [];
    for (let n = 0; n < Math.min(await loc.count(), want); n++) { const r = await loc.nth(n).evaluate((e) => [e.getBoundingClientRect().top, e.getBoundingClientRect().bottom]); found.push(r.map(Math.round)); }
    return found;
  };
  const edgeOf = async (page, width, height) => width <= 600 ? page.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
  const screens = [
    ['page', go, [['#rz-prefs-about > summary', 1], ['#rz-prefs-about a.button', 1], ['.rz-prefs-part:not([open]) > summary', 4]], true],
    ['password-refused', refusedPassword, [['#rz-prefs-password > summary', 1], ['#rz-prefs-said', 1], ['#rz-prefs-currentpassword', 1]], false],
    ['question', then(go, part('delete'), press('#rz-prefs-delete button')), [['.rz-ask h2', 1], ['.rz-askbar .button', 2]], true],
  ];
  for (const [name, reach, selectors, top] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(rowan, ...calm);
      await rowan.setViewportSize({ width, height });
      await reach(rowan);
      await rowan.waitForTimeout(200);
      if (top) await rowan.evaluate(() => scrollTo(0, 0));
      const edge = await edgeOf(rowan, width, height);
      const seen = [], whole = [], all = [];
      for (const [selector, want] of selectors) {
        // At 1280 x 650 three more parts are whole.
        const wanted = selector.startsWith('.rz-prefs-part') && width === 1280 ? 2 : want;
        const found = await rects(rowan, selector, wanted);
        seen.push(`${selector} ${JSON.stringify(found)}`);
        whole.push(found.filter(([a, b]) => a >= 0 && b <= edge).length);
        all.push(wanted);
      }
      check(`${name} at ${width} x ${height}: ${seen.join('; ')}, over ${edge}`, whole, all);
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // A refused part, and a saved one, open at their line, with the part's name over it.
  const opened = {
    'talk refused': [then(go, part('talk'), fill({ timeoffset: 'soon' }), save('talk')), 'talk'],
    'email refused': [then(go, part('email'), fill({ newemail: 'rowan@example.invalid', emailpassword: LOGIN[1] }), save('email')), 'email'],
    'password refused': [refusedPassword, 'password'],
    'mail saved': [then(go, part('mail'), save('mail')), 'mail'],
    'language saved': [then(go, part('language'), save('language')), 'language'],
  };
  const opensThere = async (who, page) => {
    for (const [name, [reach, where]] of Object.entries(opened)) {
      await set(rowan, ...calm);
      await page.setViewportSize({ width: 390, height: 844 });
      await reach(page);
      await page.waitForTimeout(200);
      const edge = await edgeOf(page, 390, 844);
      const [[title], [line]] = [await rects(page, `#rz-prefs-${where} > summary`, 1), await rects(page, '#rz-prefs-said', 1)];
      check(`${name}, ${who}: the part's name ${title}, its line ${line}, over ${edge}`, [await page.evaluate(() => location.hash), await page.locator('.rz-prefs-part[open]').count(), title[0] >= 0 && line[1] <= edge], ['#rz-prefs-said', 1, true]);
      if (pictures) await page.screenshot({ path: `${pictures}/opens-${name.replace(' ', '-')}-${who.replace(' ', '-')}.png` });
    }
  };
  await opensThere('scripts', rowan);

  // A second press while the next page loads sends nothing.
  await set(rowan, ...calm);
  await go(rowan);
  let sent = 0;
  await rowan.route('**/prefs.php?op=save*', async (route) => { sent++; await new Promise((done) => setTimeout(done, 400)); await route.continue(); });
  await part('talk')(rowan);
  await rowan.fill('[name=timeoffset]', '-5');
  await center(rowan, '#rz-prefs-talk button[type=submit]');
  await Promise.all([rowan.waitForNavigation(), rowan.locator('#rz-prefs-talk button[type=submit]').dblclick()]);
  await rowan.unroute('**/prefs.php?op=save*');
  check('two presses send one form, and its line is there', [sent, await rowan.locator('.rz-donenote').textContent()], [1, 'How you see talk is saved.']);
  // A line opens and closes with the keyboard, and the browser's Back gives a page whose button works.
  await rowan.focus('#rz-prefs-mail > summary');
  await rowan.keyboard.press('Enter');
  check('Enter opens a part', await rowan.locator('#rz-prefs-mail').evaluate((e) => e.open), true);
  await rowan.keyboard.press('Space');
  check('Space closes it', await rowan.locator('#rz-prefs-mail').evaluate((e) => e.open), false);

  // Without scripts, in a second browser, whose sign-in ends the first one's.
  const bare = await open({ javaScriptEnabled: false });
  await opensThere('no scripts', bare);
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    await set(bare, ...calm);
    await then(go, everything)(bare);
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-all-${width}.png`, fullPage: true });
    check(`the page at ${width}, no scripts: every part opens, nothing sideways`, [await bare.locator('.rz-prefs-part:not([open])').count(), await bare.evaluate(() => document.documentElement.scrollWidth <= innerWidth)], [0, true]);
    await then(go, part('talk'), async (page) => { await page.check('[name=timestamp][value="0"]'); await page.check('[type=checkbox][name=nojump]'); }, save('talk'))(bare);
    check(`talk at ${width}, no scripts: saved`, [await bare.locator('.rz-donenote').textContent(), await bare.locator('#rz-prefs-talk > summary > span').textContent(), await bare.isChecked('[type=checkbox][name=nojump]')], ['How you see talk is saved.', 'No times', true]);
    await then(go, part('delete'), press('#rz-prefs-delete button'))(bare);
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-question-${width}.png`, fullPage: true });
    await bare.click('.rz-prefs-exactly summary');
    check(`the question at ${width}, no scripts: its whole opens`, await bare.locator('.rz-prefs-exactly p').count(), 4);
    await press('.rz-askbar a.button')(bare);
    check(`the question at ${width}, no scripts: Keep Playing`, await bare.locator('.rz-title').textContent(), 'Preferences');
  }
  await then(go, part('delete'), press('#rz-prefs-delete button'), press('.rz-askbar button'))(bare);
  check('Delete My Character, no scripts: signed out, at the front page', [await bare.locator('input[name=password]').count() > 0, /(?:home|index)\.php/.test(bare.url())], [true, true]);

  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
