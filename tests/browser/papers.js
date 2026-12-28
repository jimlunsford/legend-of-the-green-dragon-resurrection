// Maintenance task 70: mail, and papers as pages of the game, in Chromium. Run by papers.py, which installs the game, makes the
// players and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip
// in CI"). node papers.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_PAPERS_PICTURES;
const ROWAN = 4, MAREN = 5, WIDE = 6;
const LOGIN = ['CrawlRowan', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1280, 650], [1440, 900], [844, 390]];
const SU_IS_GAMEMASTER = Number(process.env.RZ_GAMEMASTER), SU_GIVES_YOM_WARNING = Number(process.env.RZ_YOM_WARNING);
const SUBJECT = 'W'.repeat(255);
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const open = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    // A refused letter answers with 400, 404 or 409, which the browser notes; nothing else may be said.
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of (400|404|409)/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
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
  const WORDS = 'I hear you beat the Steam Elemental at last. Drinks at the inn are on me.\n\nMeet me by the fire when you are back.';
  // The drawings' player and letters: two unread, then the ones read.
  const calm = [
    account("gold=1457,gems=6,turns=60,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,weapon='Broadsword',armor='Chain Mail',level=8,dragonkills=0,superuser=0,location='Degolburg',specialinc='',badguy='',bufflist='a:0:{}',companions='a:0:{}',name='Yeoman Rowan',title='Yeoman',ctitle=''"),
    ['UPDATE accounts SET superuser=0 WHERE acctid=5', []],
    ['DELETE FROM mail', []],
    letter(101, MAREN, 'Drinks at the inn?', WORDS, 1), letter(102, 0, 'Your stipend', 'The game sent you 100 gold.', 20),
    letter(103, MAREN, 'About the forest', 'Take the long way home.', 30, 1), letter(104, 'Ramius', 'A word from below', 'Come and see me.', 60, 1),
    letter(105, 9999, 'Farewell', 'I am leaving.', 90, 1),
  ];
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
      if (shown(e) && !e.closest('select, svg, input, textarea') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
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
      // A subject of 255 letters with no space has to break, and a name of 25 wide letters on a narrow phone.
      if (long || !shown(parent) || parent.closest('select, option') || getComputedStyle(parent).hyphens === 'auto') continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, [width, !!long]);

  const rowan = await open();
  const go = (address) => (page) => page.goto(base + address);
  // A phone's fixed tabs cover the last pixels of a page: what is pressed is brought to the middle first.
  const center = async (page, selector) => page.locator(selector).first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
  const press = (selector) => async (page) => { await center(page, selector); await Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]); };
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const fill = (values) => async (page) => { for (const [name, value] of Object.entries(values)) await page.locator(`form.rz-paperform [name=${name}]`).evaluate((e, v) => { e.removeAttribute('maxlength'); e.value = v; }, value); };
  const send = press('.rz-letterform button[type=submit]');
  const write = go('mail.php?op=write&to=CrawlMaren');
  const wide = [['UPDATE accounts SET name=? WHERE acctid=6', ['W'.repeat(25)]], letter(110, WIDE, SUBJECT, 'W'.repeat(600), 2)];
  const gm = [account(`superuser=${SU_IS_GAMEMASTER}`)];
  const warned = [[`UPDATE accounts SET superuser=${SU_GIVES_YOM_WARNING} WHERE acctid=5`, []]];
  const full = Array.from({ length: 101 }, (_, n) => letter(200 + n, MAREN, `Letter ${n + 1}`, 'Words.', 100 + n, 1));

  // [how the page is reached, what is changed first, whether its words are too long for a line]
  const cases = {
    'inbox': [go('mail.php')],
    'inbox-none': [go('mail.php'), [['DELETE FROM mail', []]]],
    'inbox-wide': [go('mail.php'), wide, true],
    'letter': [go('mail.php?op=read&id=101')],
    'letter-game': [go('mail.php?op=read&id=102')],
    'letter-wide': [go('mail.php?op=read&id=110'), wide, true],
    'letter-none': [go('mail.php?op=read&id=9')],
    'ask': [then(go('mail.php?op=read&id=101'), press('form[action="mail.php?op=del"] button'))],
    'ask-wide': [then(go('mail.php?op=read&id=110'), press('form[action="mail.php?op=del"] button')), wide, true],
    'pick': [go('mail.php?op=pick')],
    'pick-wide': [go('mail.php?op=pick'), wide, true],
    'pick-many': [go('mail.php?op=pick'), full],
    'pick-none': [then(go('mail.php?op=pick'), press('button.rz-button-danger'))],
    'deleted': [then(go('mail.php?op=pick'), async (page) => { await page.locator('.rz-letter input').nth(1).check(); await page.locator('.rz-letter input').nth(2).check(); }, press('button.rz-button-danger'))],
    'search': [go('mail.php?op=address')],
    'search-gm': [go('mail.php?op=address'), gm],
    'search-found': [then(go('mail.php?op=address'), fill({ to: 'r' }), press('form.rz-paperform button'))],
    'search-nobody': [then(go('mail.php?op=address'), fill({ to: 'zzzz' }), press('form.rz-paperform button'))],
    'search-empty': [then(go('mail.php?op=address'), press('form.rz-paperform button'))],
    'write': [write],
    'write-warned': [write, warned],
    'write-gm': [go('mail.php?op=write&to=CrawlMaren&from=Ramius'), gm],
    'write-wide': [go('mail.php?op=write&to=CrawlWide'), wide, true],
    'reply': [go('mail.php?op=write&replyto=101')],
    'reply-open': [then(go('mail.php?op=write&replyto=101'), (page) => page.click('.rz-answering summary'))],
    'reply-wide': [then(go('mail.php?op=write&replyto=110'), (page) => page.click('.rz-answering summary')), wide, true],
    'sent': [then(write, fill({ subject: 'The inn', body: 'On my way.' }), send)],
    'refused': [then(write, fill({ subject: 'The inn', body: 'x'.repeat(1500) }), send), [], true],
    'refused-small': [then(write, fill({ subject: 'The inn', body: 'On my way.' }), async (page) => set(page, ['UPDATE accounts SET locked=1 WHERE acctid=5', []]), send, async (page) => set(page, ['UPDATE accounts SET locked=0 WHERE acctid=5', []]))],
  };
  for (const [name, [reach, queries = [], long = false]] of Object.entries(cases)) {
    await set(rowan, ...calm, ...queries);
    await reach(rowan);
    const found = [];
    for (const [width, height] of SIZES) {
      await rowan.setViewportSize({ width, height });
      found.push(...(await wrong(rowan, width, long)).map((what) => `${width}: ${what}`));
      await picture(rowan, `${name}-${width}`);
    }
    await rowan.setViewportSize({ width: 1280, height: 650 });
    check(`${name}: nothing sideways, cut, broken, small or faint at eleven sizes`, found, []);
    check(`${name}: at most one gold button, no menu, no scene`, await rowan.evaluate(() => [document.querySelectorAll('.rz-content .rz-button-primary').length <= 1, document.querySelectorAll('.rz-nav, .rz-scene, .rz-map').length]), [true, 0]);
  }

  // The other papers have their own words and layout, which tasks 71 and 72 drew: here, the frame holds them. A part of the help leads back to the help.
  await set(rowan, ...calm, ["DELETE FROM motd WHERE motditem=900", []], ["INSERT INTO motd (motditem,motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (900,'A word','The gates close at dusk.',NOW(),0,1)", []]);
  for (const address of ['motd.php', 'petition.php', 'petition.php?op=faq', 'petition.php?op=faq1', 'petition.php?op=faq2', 'petition.php?op=faq3', 'petition.php?op=primer']) {
    await rowan.goto(base + address);
    const found = [];
    for (const [width, height] of SIZES) {
      await rowan.setViewportSize({ width, height });
      if (await rowan.evaluate(() => document.documentElement.scrollWidth > innerWidth)) found.push(width);
      await picture(rowan, `${address.replace(/\W+/g, '-')}-${width}`);
    }
    check(`${address}: nothing sideways at eleven sizes`, found, []);
    check(`${address}: the way back`, await rowan.locator('.rz-main .rz-wayout').getAttribute('aria-label'), /op=(faq[123]|primer)$/.test(address) ? 'Help' : 'Back to the Game');
  }
  await rowan.setViewportSize({ width: 1280, height: 650 });

  // The first screens: what is whole over the tabs.
  const rects = async (page, selector, want) => {
    const loc = page.locator(selector);
    const found = [];
    for (let n = 0; n < Math.min(await loc.count(), want); n++) { const r = await loc.nth(n).boundingBox(); found.push([Math.round(r.y), Math.round(r.y + r.height)]); }
    return found;
  };
  const edgeOf = async (page, width, height) => width <= 600 ? page.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
  const screens = [
    ['inbox', go('mail.php'), [['.rz-mailbar a', 1], ['a.rz-letter', 4]]],
    ['letter', go('mail.php?op=read&id=101'), [['.rz-from', 1], ['.rz-mail-body', 1], ['.rz-daybar .rz-button-primary', 1]]],
    ['write', write, [['#subject', 1], ['#inputbody', 1], ['.rz-letterform button[type=submit]', 1]]],
    ['sent', then(write, fill({ subject: 'The inn', body: 'On my way.' }), send), [['.rz-donenote', 1], ['.rz-mailbar a', 1], ['a.rz-letter', 3]]],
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

  // The same tab: the header's three and the village's help, by press and by key; Back to the Game brings the village back.
  await set(rowan, ...calm);
  let windows = 0;
  rowan.context().on('page', () => { windows++; });
  const path = () => rowan.url().replace(base, '').replace(/[?&]c=[\d-]+/, '');
  for (const [name, reach, address] of [
    ['Mail', press('.rz-header a.rz-control-mail, a.rz-control-mail'), 'mail.php'], ['MoTD', press('a.rz-control-motd'), 'motd.php'], ['Petition', press('a.rz-control-petition'), 'petition.php'],
    ['the ? key', async (page) => { await Promise.all([page.waitForNavigation(), page.keyboard.press('?')]); }, 'petition.php?op=faq'],
  ]) {
    await rowan.goto(base + 'village.php');
    const title = await rowan.title();
    await reach(rowan);
    const at = path();
    await press('.rz-main .rz-wayout')(rowan);
    check(`${name} opens in the same tab, and Back to the Game brings the village back`, [at, await rowan.title(), windows], [address, title, 0]);
  }

  // Check All, which only a script shows.
  await rowan.goto(base + 'mail.php?op=pick');
  await rowan.click('[data-rz-checkall]');
  check('Check All checks each letter', await rowan.locator('.rz-letter input:checked').count(), 5);
  // The preview of colors.
  await write(rowan);
  await rowan.locator('#inputbody').pressSequentially('`$Red words');
  check('the preview shows the colors', await rowan.locator('#previewtextbody').textContent().then((text) => text.includes('Red words')), true);

  // Without scripts, in a second browser, whose sign-in ends the first one's.
  const bare = await open({ javaScriptEnabled: false });
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    for (const [name, reach] of [['inbox', go('mail.php')], ['letter', go('mail.php?op=read&id=101')], ['pick', go('mail.php?op=pick')], ['search', go('mail.php?op=address')], ['write', write], ['reply', go('mail.php?op=write&replyto=101')], ['motd', go('motd.php')], ['petition', go('petition.php')], ['faq', go('petition.php?op=faq')]]) {
      await set(bare, ...calm);
      await reach(bare);
      if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-${name}-${width}.png`, fullPage: true });
      check(`${name} at ${width}, no scripts: nothing sideways`, await bare.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    }
    await set(bare, ...calm);
    await bare.goto(base + 'mail.php?op=pick');
    check(`picking at ${width}, no scripts: no Check All`, await bare.locator('[data-rz-checkall]').isVisible(), false);
    await bare.locator('.rz-letter input').first().check();
    await press('button.rz-button-danger')(bare);
    check(`picking at ${width}, no scripts: deleted`, [await bare.locator('.rz-donenote').textContent(), await bare.locator('a.rz-letter').count()], ['The letter is deleted.', 4]);
    await bare.goto(base + 'mail.php?op=write&replyto=103');
    await bare.click('.rz-answering summary');
    check(`answering at ${width}, no scripts: the letter answered opens`, await bare.locator('.rz-answering .rz-mail-body').isVisible(), true);
    await bare.fill('#inputbody', 'x'.repeat(1025));
    await send(bare);
    check(`answering at ${width}, no scripts: refused, the words still there`, [await bare.locator('.rz-refused').textContent(), (await bare.inputValue('#inputbody')).length], ['Your letter is 1 letter too long. Shorten it and send it again. Nothing was sent.', 1025]);
    await bare.fill('#inputbody', 'Shorter.');
    await send(bare);
    check(`answering at ${width}, no scripts: sent`, [await bare.locator('.rz-donenote').textContent(), bare.url().replace(base, '')], ['Your letter to Page Maren is on its way.', 'mail.php?op=read&id=103']);
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
