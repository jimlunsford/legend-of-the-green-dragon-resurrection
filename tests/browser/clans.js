// Maintenance task 68: the clans' pages in Chromium. Run by clans.py, which installs the game, makes the players and serves
// it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node clans.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_CLANS_PICTURES;
const ROWAN = 4, TAMSIN = 5, MAREN = 6, BRAN = 7, YSOLDE = 8, GARRICK = 9, OSWIN = 10;
const LOGINS = { rowan: ['CrawlRowan', ROWAN], tamsin: ['CrawlTamsin', TAMSIN] };
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1152, 800], [1280, 650], [1440, 900], [844, 390]];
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
  const open = async (who, options = {}) => {
    const page = await visit(options);
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', LOGINS[who][0]);
    await page.fill('input[name=password]', 'Synthetic crawl player password');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': String(LOGINS[who][1]) });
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
      // A long address scrolls inside the box it is typed in, as any text box's words do.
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
      const parent = texts.currentNode.parentElement;
      // The village's own tiles hyphenate a long word on the narrowest phones.
      // The longest names, one unbroken run of wide letters, must break somewhere.
      if (!shown(parent) || parent.closest('select, option') || getComputedStyle(parent).hyphens === 'auto' || /W{10}/.test(word[0])) continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, width);

  const who = { rowan: await open('rowan'), tamsin: await open('tamsin') };
  const account = (id, change) => ['UPDATE accounts SET ' + change + ' WHERE acctid=' + id, []];
  const clan = (id, name, short, motd = '', desc = '', author = 0, descauthor = 0, say = '') =>
    ['INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (?,?,?,?,?,?,?,?)', [id, name, short, motd, desc, author, descauthor, say]];
  const join = (id, c, rank, days) => ['UPDATE accounts SET clanid=?,clanrank=?,clanjoindate=NOW() - INTERVAL ? DAY WHERE acctid=?', [c, rank, days, id]];
  const say = (author, text) => ["INSERT INTO commentary (section,author,comment,postdate) VALUES ('clan-1',?,?,NOW() - INTERVAL 1 MINUTE)", [author, text]];
  const MOTD = 'Dues are in the bank by the new day. Maren leads the hunt tonight.';
  const DESC = 'We keep the fires lit on the forest road. All levels welcome.';
  // The drawings' state: the Order of the Ember with four members and one asking, The Long Watch with one.
  const calm = [
    ['DELETE FROM clans', []], ['DELETE FROM commentary', []], ['UPDATE accounts SET clanid=0,clanrank=0,clanjoindate=NULL', []],
    ['DELETE FROM mail WHERE msgfrom=0', []],
    account(ROWAN, "name='Yeoman Rowan',gold=1457,gems=6,turns=60,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,weapon='Broadsword',armor='Chain Mail',hashorse=1"),
    account(TAMSIN, "name='Farmgirl Tamsin',gold=50,gems=0,turns=14,hitpoints=10,maxhitpoints=10,experience=12,weapon='Fists',armor='T-Shirt'"),
    account(MAREN, "name='Page Maren'"), account(BRAN, "name='Knight Brannock'"), account(YSOLDE, "name='Farmgirl Ysolde'"), account(OSWIN, "name='Farmboy Oswin'"),
    clan(1, 'Order of the Ember', 'EMBER', MOTD, DESC, ROWAN, ROWAN), clan(2, 'The Long Watch', 'WATCH'),
    join(ROWAN, 1, 30, 20), join(MAREN, 1, 20, 10), join(BRAN, 1, 10, 8), join(YSOLDE, 1, 10, 5), join(OSWIN, 1, 0, 1), join(GARRICK, 2, 30, 30),
    say(ROWAN, 'Hunt at dusk. Bring potions.'), say(MAREN, 'I will be there.'), say(BRAN, 'Aye.'),
  ];
  // Names as long as the game lets them be, and wide letters.
  const long = [
    ['UPDATE clans SET clanname=?,clanshort=? WHERE clanid=1', ['W'.repeat(50), 'WWWWW']],
    account(ROWAN, "name='" + 'W'.repeat(25) + "'"), account(MAREN, "name='" + 'W'.repeat(25) + "'"), account(OSWIN, "name='" + 'W'.repeat(25) + "'"),
  ];
  const rich = account(TAMSIN, 'gold=12050,gems=18');
  const codes = ['UPDATE clans SET clanmotd=?,clandesc=? WHERE clanid=1', ['`^Dues `bare`n`iin `c`$the bank.', '`c`@Fires `b`&lit.']];
  const blocked = ["UPDATE clans SET clandesc='Description blocked for inappropriate usage.',descauthor=4294967295 WHERE clanid=1", []];
  const noleader = [account(ROWAN, 'clanrank=10'), account(MAREN, 'clanrank=20')];

  const center = async (page, selector) => page.locator(selector).first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
  const press = (selector) => async (page) => { await center(page, selector); await Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]); };
  const click = (selector) => async (page) => { await center(page, selector); await page.locator(selector).first().click(); };
  const go = (address) => (page) => page.goto(base + address);
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const fill = (values) => async (page) => { for (const [name, value] of Object.entries(values)) await page.locator(`[name=${name}]`).evaluate((e, v) => { e.removeAttribute('maxlength'); e.value = v; }, value); };
  const hall = go('clan.php'), lobby = go('clan.php'), start = go('clan.php?op=new'), members = go('clan.php?op=membership'), words = go('clan.php?op=motd'),
    clans = go('clan.php?op=list'), one = go('clan.php?detail=2'), ember = go('clan.php?detail=1');
  const save = press('.rz-clanwords .rz-daybar button');
  const found = press('.rz-founding .rz-daybar button');
  const asked = then(lobby, press('.rz-clanask button'));
  const manage = click('.rz-manage > summary');
  const stale = async (page) => { await set(page, ["UPDATE clans SET clanmotd='Theirs' WHERE clanid=1", []]); };
  const question = (address, button) => then(go(address), press(button));
  const leave = then(go('clan.php?op=withdrawconfirm'), press('.rz-askbar button'));

  const cases = {
    'lobby': ['tamsin', lobby],
    'lobby-long': ['tamsin', lobby, long],
    'lobby-no-clans': ['tamsin', lobby, [['DELETE FROM clans', []], ['UPDATE accounts SET clanid=0,clanrank=0', []]]],
    'asked': ['tamsin', asked],
    'pending': ['tamsin', then(asked, lobby)],
    'took-back': ['tamsin', then(asked, lobby, press('.rz-clanpress button'))],
    'start': ['tamsin', start, [rich]],
    'start-short': ['tamsin', start],
    'start-refused': ['tamsin', then(start, fill({ clanname: 'Hall 9', clanshort: 'HALL' }), found), [rich]],
    'started': ['tamsin', then(start, fill({ clanname: 'The Long Night', clanshort: 'NIGHT' }), found), [rich]],
    'waiting': ['tamsin', go('clan.php?op=waiting')],
    'clans-none': ['tamsin', clans],
    'one-clan-none': ['tamsin', one],
    'hall': ['rowan', hall],
    'hall-long': ['rowan', hall, long],
    'hall-codes': ['rowan', hall, [codes]],
    'hall-no-leader': ['rowan', hall, noleader],
    'members': ['rowan', members],
    'members-long': ['rowan', then(members, manage), long],
    'members-manage': ['rowan', then(members, manage)],
    'members-founder': ['rowan', members, [account(ROWAN, 'clanrank=31')]],
    'members-member': ['rowan', members, [account(ROWAN, 'clanrank=10')]],
    'members-pressed': ['rowan', then(members, manage, press('.rz-managed button'))],
    'question-remove': ['rowan', then(members, manage, press('.rz-managed button.rz-button-danger'))],
    'question-turn-down': ['rowan', question('clan.php?op=membership', '.rz-clandecide button.rz-button-danger')],
    'question-leave': ['rowan', go('clan.php?op=withdrawconfirm')],
    'question-leave-only-leader': ['rowan', go('clan.php?op=withdrawconfirm'), long],
    'question-leave-last': ['rowan', go('clan.php?op=withdrawconfirm'), [account(MAREN, 'clanid=0'), account(BRAN, 'clanid=0'), account(YSOLDE, 'clanid=0')]],
    'left': ['rowan', leave],
    'words': ['rowan', words],
    'words-long': ['rowan', then(words, fill({ clanmotd: 'w '.repeat(2105) }), save)],
    'words-over': ['rowan', then(words, fill({ clanmotd: 'Mine' }), stale, save)],
    'words-saved': ['rowan', then(words, save)],
    'words-blocked': ['rowan', words, [blocked]],
    'clans': ['rowan', clans],
    'one-clan': ['rowan', ember, [codes]],
    'one-clan-moderator': ['rowan', then(ember, click('.rz-clanedit summary')), [account(ROWAN, 'superuser=16')]],
  };
  const reachCase = async (page, reach, queries) => {
    await set(page, ...calm, ...queries, account(ROWAN, 'allowednavs=\'a:0:{}\''));
    await page.setViewportSize({ width: 1280, height: 650 });
    await reach(page);
  };
  for (const [name, [player, reach, queries = []]] of Object.entries(cases)) {
    const page = who[player];
    await reachCase(page, reach, queries);
    const found = [];
    for (const [width, height] of SIZES) {
      await page.setViewportSize({ width, height });
      found.push(...(await wrong(page, width)).map((what) => `${width}: ${what}`));
      await picture(page, `${name}-${width}`);
    }
    await page.setViewportSize({ width: 1280, height: 650 });
    check(`${name}: nothing sideways, cut, broken, small or faint at twelve sizes`, found, []);
    await set(page, account(ROWAN, 'superuser=0'));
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
    ['the hall', 'rowan', hall, [], [['.rz-clanword', 1], ['.rz-talkform input[name=insertcommentary], .rz-talkform textarea', 1]]],
    ['the members', 'rowan', members, [], [['#rz-waiting + ul > li:first-child', 1], ['#rz-waiting + ul > li:first-child button', 2]]],
    ['the lobby', 'tamsin', lobby, [], [['.rz-clanrow', 2], ['.rz-clanask button', 2]]],
    ['starting a clan', 'tamsin', start, [rich], [['.rz-needs li', 2], ['.rz-founding input[type=text]', 2]]],
    ['the clan\'s words', 'rowan', words, [], [['.rz-clanwords textarea', 2]]],
  ];
  for (const [name, player, reach, queries, per] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      const page = who[player];
      await set(page, ...calm, ...queries);
      await page.setViewportSize({ width, height });
      await reach(page);
      await page.evaluate(() => scrollTo(0, 0));
      const edge = await edgeOf(page, width, height);
      const parts = [], whole = [], all = [];
      for (const [selector, want] of per) {
        const found = await rects(page, selector, want);
        parts.push(`${selector} ${JSON.stringify(found)}`);
        whole.push(found.filter(([, b]) => b <= edge).length);
        all.push(want);
      }
      check(`${name} at ${width} x ${height}: ${parts.join('; ')}, over ${edge}`, whole, all);
      if (pictures) await page.screenshot({ path: `${pictures}/first-${name.replace(/[^a-z]+/gi, '-')}-${width}.png` });
    }
  }

  // A refused page opens at its first wrong box: the reason and the box on the first screen.
  const refused = [
    ['name', 'tamsin', then(start, fill({ clanname: 'Hall 9', clanshort: 'HALL' }), found), [rich], '#rz-clanname'],
    ['short name', 'tamsin', then(start, fill({ clanname: 'Fine Hall', clanshort: 'F' }), found), [rich], '#rz-clanshort'],
    ['long text', 'rowan', then(words, fill({ clanmotd: 'w '.repeat(2105) }), save), [], '#rz-clanmotd'],
    ['long about', 'rowan', then(words, fill({ clandesc: 'w '.repeat(2105) }), save), [], '#rz-clandesc'],
  ];
  const opensThere = async (mode, pages) => {
    for (const [name, player, reach, queries, box] of refused) {
      const page = pages[player];
      await set(page, ...calm, ...queries);
      await page.setViewportSize({ width: 390, height: 844 });
      await reach(page);
      await page.waitForTimeout(300);
      const edge = await edgeOf(page, 390, 844);
      const at = async (selector) => page.locator(selector).evaluate((e) => [Math.round(e.getBoundingClientRect().top), Math.round(e.getBoundingClientRect().bottom)]);
      const [l, b, w] = [await at(`label[for=${box.slice(1)}]`), await at(box), await at('#rz-clan-why')];
      const hash = await page.evaluate(() => location.hash);
      check(`a refused ${name}, ${mode}: opened at ${hash}, the label ${l}, the box ${b}, the reason ${w}, over ${edge}`,
        [hash, l[0] >= 0 && b[0] >= 0 && w[1] <= edge], ['#rz-clan-why', true]);
      if (pictures) await page.screenshot({ path: `${pictures}/refused-${name.replace(' ', '-')}-${mode.replace(' ', '-')}.png` });
    }
  };
  await opensThere('scripts', who);
  // "Waiting to Join" opens the members at those waiting.
  await set(who.rowan, ...calm);
  await who.rowan.setViewportSize({ width: 390, height: 844 });
  await who.rowan.goto(base + 'clan.php');
  await press('.rz-clanlinks a[href$="#rz-waiting"]')(who.rowan);
  const waiting = await who.rowan.locator('#rz-waiting').evaluate((e) => Math.round(e.getBoundingClientRect().top));
  check(`Waiting to Join opens at those waiting, its heading at ${waiting}`, waiting >= 0 && waiting < 200, true);

  // Without scripts, in a second browser, whose sign-in ends the first one's.
  const bare = { rowan: await open('rowan', { javaScriptEnabled: false }), tamsin: await open('tamsin', { javaScriptEnabled: false }) };
  await opensThere('no scripts', bare);
  for (const width of [390, 1280]) {
    for (const [name, player, reach, queries = []] of [['hall', 'rowan', hall], ['members', 'rowan', members], ['lobby', 'tamsin', lobby], ['start', 'tamsin', start, [rich]], ['words', 'rowan', words]]) {
      const page = bare[player];
      await set(page, ...calm, ...queries);
      await page.setViewportSize({ width, height: 844 });
      await reach(page);
      if (pictures) await page.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true });
      check(`${name} at ${width}, no scripts: nothing sideways`, await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    }
    await bare.rowan.setViewportSize({ width, height: 844 });
    await set(bare.rowan, ...calm);
    await members(bare.rowan);
    await manage(bare.rowan);
    check(`members at ${width}, no scripts: Manage opens its buttons`, await bare.rowan.locator('.rz-manage[open] button').first().isVisible(), true);
    if (pictures) await bare.rowan.screenshot({ path: `${pictures}/no-scripts-manage-${width}.png`, fullPage: true });
    await press('.rz-managed button')(bare.rowan);
    check(`members at ${width}, no scripts: a promotion`, await bare.rowan.locator('.rz-donenote').textContent(), 'Page Maren is a Leader now.');
    await bare.tamsin.setViewportSize({ width, height: 844 });
    await set(bare.tamsin, ...calm);
    await asked(bare.tamsin);
    check(`asking at ${width}, no scripts`, await bare.tamsin.locator('.rz-answer h2').textContent(), 'You Asked to Join');
    await press('.rz-clanpress button')(bare.tamsin);
    check(`taking it back at ${width}, no scripts`, await bare.tamsin.locator('.rz-answer h2').textContent(), 'You Took It Back');
    await set(bare.tamsin, ...calm, rich);
    await start(bare.tamsin);
    await bare.tamsin.fill('#rz-clanname', 'The Long Night');
    await bare.tamsin.fill('#rz-clanshort', 'NIGHT');
    await found(bare.tamsin);
    check(`starting at ${width}, no scripts`, await bare.tamsin.locator('.rz-answer h2').textContent(), 'The Long Night Is Yours');
    await set(bare.rowan, ...calm);
    await words(bare.rowan);
    await bare.rowan.fill('#rz-clanmotd', 'New word');
    await save(bare.rowan);
    check(`words at ${width}, no scripts: saved`, await bare.rowan.locator('.rz-donenote').textContent(), "The clan's words are saved.");
    await set(bare.rowan, ...calm);
    await leave(bare.rowan);
    check(`leaving at ${width}, no scripts`, await bare.rowan.locator('.rz-answer h2').textContent(), 'You Left Order of the Ember');
    if (pictures) await bare.rowan.screenshot({ path: `${pictures}/no-scripts-left-${width}.png`, fullPage: true });
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
