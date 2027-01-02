// Maintenance task 71: the Daily News, the Message of the Day and asking for help, in Chromium. Run by news_and_help.py, which
// installs the game, makes the players and serves it (tap_targets.py's harness); CI has no browser, so this is a local check
// (CLAUDE.md, "No test may skip in CI"). node news_and_help.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_NEWS_PICTURES;
const ROWAN = 4, MAREN = 5, WIDE = 6;
const LOGIN = ['CrawlRowan', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1280, 650], [1440, 900], [844, 390]];
const SU_EDIT_COMMENTS = Number(process.env.RZ_EDIT_COMMENTS), SU_POST_MOTD = Number(process.env.RZ_POST_MOTD);
const LONG = 'W'.repeat(200);
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const open = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    // A refused petition answers with 400, 403, 404, 409 or 429, which the browser notes; nothing else may be said.
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of (400|403|404|409|429)/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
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
  const account = (change) => ['UPDATE accounts SET ' + change + ' WHERE acctid=4', []];
  const letter = (id, from, subject, body, ago, seen = 0) => ['INSERT INTO mail (messageid,msgfrom,msgto,subject,body,sent,seen) VALUES (?,?,4,?,?,DATE_SUB(?, INTERVAL ? HOUR),?)', [id, String(from), subject, body, new Date().toISOString().slice(0, 19).replace('T', ' '), ago, seen]];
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
      // A long address scrolls inside the box it is typed in, as any text box's words do.
      // A post's dots stand 12px into the card's own edge (maintenance task 96).
      if (shown(e) && !e.closest('select, svg, input, textarea') && e.scrollWidth > e.clientWidth + (e.querySelector('.rz-post-more') ? 13 : 1) && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
    }
    if (width <= 600) for (const e of main.querySelectorAll('a, button, summary, label:has(> input), input:not([type=hidden]):not(label > input), select, textarea')) {
      const rects = [...e.getClientRects()], w = Math.max(...rects.map((r) => r.width)), h = Math.max(...rects.map((r) => r.height));
      if (shown(e) && (w < 43.9 || h < 43.9)) found.push(`small ${(e.textContent || e.name || e.value || '').trim().slice(0, 30)} ${Math.round(w)}x${Math.round(h)}`);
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
      // A title or an answer of 200 letters with no space has to break, and a name of 25 wide letters on a narrow phone.
      if (long || !shown(parent) || parent.closest('select, option') || getComputedStyle(parent).hyphens === 'auto') continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, [width, !!long]);


  // The drawings' day: today's lines, the newest first, one of yesterday, a poll and two messages.
  const at = (days) => new Date(Date.now() - days * 86400000).toISOString().slice(0, 10);
  const serialized = (values) => `a:${values.length}:{` + values.map((value, n) => `i:${n};` + (Array.isArray(value) ? serialized(value) : typeof value === 'number' ? `i:${value};`
    : value === true ? 'b:1;' : `s:${Buffer.byteLength(value)}:"${value}";`)).join('') + '}';
  const line = (days, text, ...values) => ['INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES (?,?,5,?,?)', [text, at(days), values.length ? serialized(values) : '', 'news']];
  const TAUNT = [true, 'taunts', '`5"`6Just wait for my revenge, `4%s`6. It will be swift!`5" %s declares.', 'A Hell Hound', 'Yeoman Corwin'];
  const slain = (name) => line(0, '`%%s`5 has been slain %s by %s.`n%s', name, 'in the forest', 'A Hell Hound', TAUNT);
  const today = [
    line(0, '`^A strange awakening takes place in the world.`0'), line(0, '`&%s has slain the hideous creature known as `@The Green Dragon`&.  All across the land, people rejoice!', 'Baroness Hespera'),
    slain('Yeoman Corwin'), line(0, '`%%s`3 has defeated his master, `%%s`3 to advance to level `^%s`3 after `^%s`3 days!!', 'Yeoman Corwin', 'Dwiredan', 10, 12),
  ];
  const message = (id, title, words, days, type = 0) => ['INSERT INTO motd (motditem,motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (?,?,?,?,?,1)', [id, title, words, at(days) + ' 00:00:01', type]];
  const options = (answers) => 'a:' + answers.length + ':{' + answers.map((a, n) => `i:${n};s:${Buffer.byteLength(a)}:"${a}";`).join('') + '}';
  const poll = (id, title, words, answers, days = 0) => message(id, title, `a:2:{s:4:"body";s:${Buffer.byteLength(words)}:"${words}";s:3:"opt";${options(answers)}}`, days, 1);
  const votes = (id, counts) => counts.flatMap((count, choice) => Array.from({ length: count }, (_, n) => ['INSERT INTO pollresults (choice,account,motditem) VALUES (?,?,?)', [choice, 1000 + choice * 10 + n, id]]));
  const forget = [['DELETE FROM news', []], ['DELETE FROM motd', []], ['DELETE FROM pollresults', []], ['DELETE FROM petitions', []], ['DELETE FROM mail', []], ["DELETE FROM commentary WHERE section='motd'", []]];
  const hunt = [poll(900, 'Which night for the hunt?', 'Pick the night that suits you best.', ['Friday', 'Saturday', 'Sunday']), ...votes(900, [1, 3, 1])];
  const calm = [
    account("gold=1457,gems=6,turns=60,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,weapon='Broadsword',armor='Chain Mail',level=8,dragonkills=0,superuser=0,location='Degolburg',specialinc='',badguy='',bufflist='a:0:{}',companions='a:0:{}',name='Yeoman Rowan',title='Yeoman',ctitle='',alive=1,emailaddress='rowan@example.invalid'"),
    ["UPDATE accounts SET name='Farmboy Keeper' WHERE acctid=1", []],
    ...forget, line(1, '`#%s quietly passed from this world.', 'Page Maren'), ...today, ...hunt,
    message(901, 'Welcome to Degolburg', 'The gates are open. Read the F.A.Q. first, buy a weapon before you enter the forest, and put your gold in the bank before you sleep.', 3),
    message(902, 'The Bridge Is Mended', 'The road to the forest is open again. Mind the third plank.', 45),
    letter(101, MAREN, 'Drinks at the inn?', 'You will `$pay`0 for this.\n\nEvery coin.', 1),
  ];

  const rowan = await open();
  const go = (address) => (page) => page.goto(base + address);
  const center = async (page, selector) => page.locator(selector).first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
  const press = (selector) => async (page) => { await center(page, selector); await Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]); };
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const fill = (values) => async (page) => { for (const [name, value] of Object.entries(values)) await page.locator(`form.rz-petition [name=${name}]`).evaluate((e, v) => { e.value = v; }, value); };
  const send = press('.rz-petition button[type=submit]');
  const vote = async (page) => { await page.locator('.rz-poll-row input').nth(1).check(); await press('.rz-motd-poll form[action*=vote] button')(page); };
  const many = (count, days) => Array.from({ length: count }, (_, n) => line(days, '%s won %s gold after rolling %s sixes in the %s.', 'Page Maren', n + 1, 2, 'Dark Horse Tavern'));
  const broad = ['UPDATE accounts SET name=? WHERE acctid IN (1,4,6)', ['W'.repeat(25)]];
  // A Wednesday at least three days back, whose neighbors are the longest names a row can have.
  const wednesday = 3 + (new Date(Date.now() - 3 * 86400000).getUTCDay() + 4) % 7;
  const month = at(45).slice(0, 7);
  const cases = {
    'news': [go('news.php')],
    'news-none': [go('news.php'), forget],
    'news-day': [go(`news.php?offset=${wednesday}`), [line(wednesday + 2, 'Old news.'), ...many(3, wednesday)]],
    'news-thursday': [go(`news.php?offset=${wednesday - 1}`), [line(wednesday + 2, 'Old news.'), ...many(3, wednesday - 1)]],
    'news-pages': [go('news.php?page=2'), many(120, 0)],
    'news-wide': [go('news.php'), [slain('W'.repeat(25)), message(910, LONG, 'Words.', 0)], true],
    'news-dead': [go('news.php'), [account('alive=0,hitpoints=0')]],
    'news-moderator': [go('news.php'), [account(`superuser=${SU_EDIT_COMMENTS}`), slain('W'.repeat(25)), ['UPDATE news SET arguments=? WHERE newstext LIKE ?', ['a:1:{i:0;O:1:"x":0:{}}', '`^A strange%']]], true],
    'bio': [go('bio.php?char=5&tab=honors')],
    'motd': [go('motd.php')],
    'motd-voted': [then(go('motd.php'), vote)],
    'motd-none': [go('motd.php'), forget],
    'motd-wide': [go('motd.php'), [['DELETE FROM motd WHERE motditem=900', []], broad, poll(911, LONG, LONG, [LONG, 'No'], 0), ...votes(911, [2, 1])], true],
    'motd-staff': [go('motd.php'), [account(`superuser=${SU_POST_MOTD}`)]],
    'motd-month': [go(`motd.php?month=${month}`)],
    'motd-month-none': [go('motd.php?month=2001-09')],
    'motd-unread-poll': [go('motd.php'), [message(912, 'A broken poll', 'not a poll', 0, 1)]],
    'motd-refused': [then(go('motd.php'), press('.rz-motd-poll form[action*=vote] button'))],
    'petition': [go('petition.php')],
    'petition-no-address': [go('petition.php'), [account("emailaddress=''")]],
    'petition-wide': [go('petition.php'), [broad, account("emailaddress='" + 'w'.repeat(110) + "@example.invalid'")], true],
    'petition-long': [then(go('petition.php'), fill({ description: 'x'.repeat(4108) }), send), [], true],
    'petition-empty': [then(go('petition.php'), send)],
    'petition-sent': [then(go('petition.php'), fill({ description: 'I am stuck.' }), send)],
    'petition-letter': [go('petition.php?letter=101')],
    'petition-letter-wide': [go('petition.php?letter=110'), [broad, letter(110, WIDE, 'W'.repeat(255), 'W'.repeat(1000), 1)], true],
    'petition-letter-none': [go('petition.php?letter=7')],
    'petition-abuse': [go('petition.php?abuse=yes&problem=' + encodeURIComponent('Abuse of the board:\nFrom: Page Maren\n' + 'word '.repeat(60)))],
    'petition-limit': [then(go('petition.php'), async (page) => set(page, ...Array.from({ length: 5 }, () => ['INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (4,?,0,?,?,?,?)', [new Date().toISOString().slice(0, 19).replace('T', ' '), 'x', '', '127.0.0.1', '']])), fill({ description: 'I am stuck.' }), send)],
    'petition-get': [go('petition.php?op=submit')],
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
  for (const [name, [reach, queries = [], long = false]] of Object.entries(cases)) {
    await set(rowan, ...calm, ...queries);
    await reach(rowan);
    await look(rowan, name, long);
    const staff = /moderator|bio/.test(name);
    check(`${name}: at most one gold button beside the talk's${staff ? '' : ' and no menu'}`, await rowan.evaluate((staff) => [document.querySelectorAll('.rz-content .rz-button-primary:not(.rz-talkplace *)').length <= 1, staff || document.querySelectorAll('.rz-nav').length === 0], staff), [true, true]);
    check(`${name}: every button and box has a name of its own`, await rowan.evaluate(() => {
      const names = [...document.querySelectorAll('.rz-content button, .rz-content input:not([type=hidden]), .rz-content select, .rz-content textarea')].map((e) => (e.getAttribute('aria-label') || [...(e.labels || [])].map((l) => l.textContent.trim()).join(' ') || e.textContent.trim() || e.value).replace(/\s+/g, ' '));
      return names.filter((n, at) => n === '' || names.indexOf(n) !== at);
    }), []);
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
    ['news', go('news.php'), [['.rz-daynav', 1], ['.rz-newslist > li', 3]]],
    ['motd', go('motd.php'), [['.rz-motd-title', 1], ['.rz-poll-row', 3], ['.rz-motd-poll form[action*=vote] button', 1]]],
    ['petition', go('petition.php'), [['.rz-from', 1], ['#petition-description', 1], ['.rz-petition button[type=submit]', 1]]],
    ['motd-month', go(`motd.php?month=${month}`), [['.rz-motd-months', 1], ['.rz-motd', 1], ['.rz-people-links a', 1]]],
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

  // The list of months opens nothing by itself.
  await set(rowan, ...calm);
  await rowan.goto(base + 'motd.php');
  await rowan.selectOption('#motd-month', month);
  await rowan.waitForTimeout(300);
  check('a month that is picked waits for its button', rowan.url(), base + 'motd.php');
  await press('.rz-motd-months button')(rowan);
  check('its button opens it', [rowan.url(), await rowan.locator('.rz-motd-title').allTextContents()], [`${base}motd.php?month=${month}`, ['The Bridge Is Mended']]);

  // Without scripts, in a second browser, whose sign-in ends the first one's.
  const bare = await open({ javaScriptEnabled: false });
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    for (const [name, reach] of [['news', go('news.php')], ['motd', go('motd.php')], ['month', go(`motd.php?month=${month}`)], ['petition', go('petition.php')], ['letter', go('petition.php?letter=101')], ['bio', go('bio.php?char=5&tab=honors')]]) {
      await set(bare, ...calm);
      await reach(bare);
      if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true });
      check(`${name} at ${width}, no scripts: nothing sideways`, await bare.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    }
    await set(bare, ...calm);
    await bare.goto(base + 'motd.php');
    await vote(bare);
    check(`voting at ${width}, no scripts`, [await bare.locator('.rz-donenote').textContent(), await bare.locator('.rz-poll-row input').nth(1).isChecked()], ['Your vote is in: Saturday.', true]);
    await bare.selectOption('#motd-month', month);
    await press('.rz-motd-months button')(bare);
    check(`a month at ${width}, no scripts`, await bare.locator('.rz-motd-title').allTextContents(), ['The Bridge Is Mended']);
    await bare.goto(base + 'petition.php');
    await bare.fill('#petition-description', 'x'.repeat(4097));
    await send(bare);
    check(`a petition at ${width}, no scripts: refused, the words still there`, [await bare.locator('.rz-refused').textContent(), (await bare.inputValue('#petition-description')).length], ['Your petition is 1 letter too long. Shorten it and send it again. Nothing was sent.', 4097]);
    await bare.fill('#petition-description', 'Shorter.');
    await send(bare);
    await bare.reload();
    check(`a petition at ${width}, no scripts: sent, and a reload shows it again`, [await bare.locator('.rz-donenote').textContent(), bare.url().replace(base, '')], ['Your petition has been sent to the server admin.', 'petition.php?op=sent']);
  }

  // A visitor.
  const visitor = await (await browser.newContext({ viewport: { width: 1280, height: 650 } })).newPage();
  visitor.on('console', (m) => { if (/Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
  await set(rowan, ...calm);
  for (const [name, reach] of [['visitor-news', go('news.php')], ['visitor-motd', go('motd.php')], ['visitor-petition', go('petition.php')],
    ['visitor-refused', then(go('petition.php'), fill({ charname: 'n'.repeat(70), description: 'Help.' }), send)], ['visitor-sent', then(go('petition.php'), fill({ charname: 'Ann', description: 'Help.' }), send)]]) {
    await reach(visitor);
    await look(visitor, name, name === 'visitor-refused');
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
