// Maintenance task 100: a name in a line, and the list of players while one is written, in Chromium, played as a player plays it, by its links. Run by names.py, which installs the game, prepares
// the accounts and what they said, and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node names.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const [base, out] = process.argv.slice(2);
const SHOTS = process.env.RZ_SHOTS || '';
const WIDTHS = [320, 390, 768, 1366];
// The parts to run: the widths, "keys" and "rest"; all of them unless RZ_PARTS names some. Each can have a game of its own, so they can run at the same time.
const parts = process.env.RZ_PARTS ? process.env.RZ_PARTS.split(',') : [...WIDTHS.map(String), 'keys', 'rest'];
const steps = [];
const check = (step, found, wanted) => { steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found }); if (process.env.RZ_LOUD) { const { ok } = steps[steps.length - 1]; console.error(ok ? 'ok  ' : 'FAIL', Math.round(process.uptime()), step, ok ? '' : JSON.stringify(found)); } };
const holds = (step, found) => check(step, found, true);

(async () => {
  const browser = await chromium.launch();
  const open = async (login, width, options = {}, before = null) => {
    const phone = width < 601;
    const context = await browser.newContext({ viewport: { width, height: phone ? 844 : 900 }, deviceScaleFactor: 2, hasTouch: phone, ...options });
    if (before) await context.addInitScript(before);
    const page = await context.newPage();
    page.messages = [];
    page.asked = [];
    page.on('console', (m) => page.messages.push(m.text()));
    page.on('pageerror', (e) => page.messages.push(String(e)));
    page.on('request', (r) => page.asked.push([r.method(), r.url().replace(base, ''), r.headers().referer || '', r.postData() || '']));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', login);
    await page.fill('input[name=password]', 'Synthetic crawl player password');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    if ((await page.textContent('h1')).includes('Corrupted')) await go(page, '.rz-main a');
    return page;
  };
  const go = async (page, selector) => Promise.all([page.waitForNavigation(), page.click(selector)]);
  const shot = async (page, name, fullPage = false) => { if (SHOTS) await page.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage }); };
  const fits = (page) => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  const words = (page, selector) => page.$$eval(selector, (all) => all.map((e) => e.textContent.replace(/\s+/g, ' ').trim()));
  const at = (text) => `ul.rz-posts > li.rz-post:has(> .rz-comment-body > .rz-comment-text:has-text("${text}"))`;
  // Each control of the page's own part that is smaller than a finger, a name in a line and the list's rows among them.
  const small = (page) => page.$$eval('.rz-main a, .rz-main button, .rz-main summary, .rz-main input:not([type=hidden]), .rz-main [role=option], .rz-tabbar a', (all) => all.filter((e) => {
    const r = e.getBoundingClientRect();
    return r.width && !e.closest('[aria-hidden=true]') && !e.matches('.rz-skip') && (r.width < 43.9 || r.height < 43.9);
  }).map((e) => `${e.textContent.trim().slice(0, 30) || e.className} ${Math.round(e.getBoundingClientRect().width)}x${Math.round(e.getBoundingClientRect().height)}`));
  // And each whose middle, or what shows of it, a finger doesn't reach: another one lies over it.
  const covered = (page) => page.evaluate(() => {
    const found = [];
    for (const e of document.querySelectorAll('ul.rz-posts a, ul.rz-posts button, ul.rz-posts summary')) {
      if (e.closest('[aria-hidden=true]') || !e.getClientRects().length || e.closest('details:not([open]) > :not(summary)')) continue;
      e.scrollIntoView({ block: 'center' });
      const range = document.createRange(); range.selectNodeContents(e);
      const r = e.matches('button, summary') ? e.getBoundingClientRect() : range.getBoundingClientRect();
      const there = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
      if (!there || (there !== e && !e.contains(there))) found.push(`${e.textContent.trim().slice(0, 30)} under ${there ? there.className || there.nodeName : 'nothing'}`);
    }
    scrollTo(0, 0);
    return found;
  });
  // The open list: its rows, which one is chosen, and where it stands; null with none.
  const list = (page) => page.evaluate(() => {
    const ul = document.querySelector('.rz-atlist'), all = document.querySelectorAll('.rz-atlist').length;
    if (!ul) return null;
    const field = document.activeElement, r = ul.getBoundingClientRect(), f = field.getBoundingClientRect(), bar = document.querySelector('.rz-tabbar');
    const top = bar && bar.getBoundingClientRect().height ? bar.getBoundingClientRect().top : innerHeight;
    const reached = [...ul.children].every((li) => { const o = li.getBoundingClientRect(); return li.contains(document.elementFromPoint(o.left + o.width / 2, o.top + o.height / 2)); });
    return { all, rows: [...ul.children].map((li) => li.textContent), heights: [...new Set([...ul.children].map((li) => li.getBoundingClientRect().height))], chosen: [...ul.children].filter((li) => li.getAttribute('aria-selected') === 'true').map((li) => li.textContent),
      faces: [...ul.querySelectorAll('img')].every((i) => i.complete && i.naturalWidth > 0 && i.alt === ''), under: Math.round(r.top - f.bottom), left: Math.round(r.left - f.left), inside: r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= top, field: f.top >= 0, reached,
      heard: { role: field.getAttribute('role'), expanded: field.getAttribute('aria-expanded'), controls: field.getAttribute('aria-controls') === ul.id, active: (document.getElementById(field.getAttribute('aria-activedescendant')) || {}).textContent, list: `${ul.getAttribute('role')} ${ul.getAttribute('aria-label')} ${ul.getAttribute('aria-live')}`, rows: [...new Set([...ul.children].map((li) => li.getAttribute('role')))], says: field.form.querySelector('[role=status]').textContent } };
  });
  const closed = (page) => page.evaluate(() => { const field = document.querySelector('[role=combobox]'); return !document.querySelector('.rz-atlist') && field.getAttribute('aria-expanded') === 'false' && !field.hasAttribute('aria-activedescendant') && !field.hasAttribute('aria-controls') && field.form.querySelector('[role=status]').textContent === ''; });
  const opens = (page) => page.waitForSelector('.rz-atlist');
  const held = (page) => page.evaluate(() => [document.activeElement.value, document.activeElement.selectionStart]);
  const BR = ['Knight Brannock', 'Farmgirl Brienne'];
  const button = '.rz-header-actions .rz-control-feed', tab = '.rz-tabbar a[href="feed.php"]', box = '#inputinsertcommentary';

  for (const width of WIDTHS.filter((width) => parts.includes(String(width)))) {
    const phone = width < 601, n = (words) => `${width}: ${words}`, press = (page, selector) => (phone ? page.tap(selector) : page.click(selector));
    const page = await open('NameRowan', width);
    await go(page, phone ? tab : button);
    await shot(page, `feed-${width}`);
    const maren = at('@Rowan, are you coming out with us? @Brannock has the lantern.');
    check(n('the names in a post are gold links to their pages'), await page.$$eval(`${maren} .rz-at`, (all) => all.map((a) => [a.textContent, a.getAttribute('href'), a.getAttribute('rel'), getComputedStyle(a).color === getComputedStyle(document.querySelector('.rz-feedtabs a[aria-current]')).color])),
      [['@Rowan', 'bio.php?char=4&from=feed', 'noreferrer', true], ['@Brannock', 'bio.php?char=6&from=feed', 'noreferrer', true]]);
    check(n('"Named you" is not on Everyone'), await page.$$eval('.rz-named', (all) => all.length), 0);
    check(n('the number is two: a post and a reply that name him, and the answer'), phone ? await words(page, `${tab} .rz-tabmark`) : [await page.getAttribute(button, 'aria-label')], phone ? ['3'] : ['Feed: 3 new']);
    await go(page, '.rz-feedtabs a:has-text("Replies")');
    await shot(page, `replies-${width}`);
    check(n('Replies: the post that names him, the one with a reply that does, and his own'), await words(page, 'ul.rz-posts > li.rz-post > .rz-comment-body > .rz-comment-text'), ['@Rowan, are you coming out with us? @Brannock has the lantern.', 'Who took my chair?', 'Looking for two for the hunt at dusk. Level 8 and up. Bring your own potions.']);
    check(n('"Named you" after the time of each that does'), [await words(page, '.rz-post-from:has(.rz-named)'), await words(page, '.rz-post-replies .rz-comment-head:has(.rz-named) .rz-named-when')], [['Degolburg Square · 4m · Named you'], ['15m · Named you']]);
    for (const name of ['Everyone', 'Replies']) {
      await go(page, `.rz-feedtabs a:has-text("${name}")`);
      holds(n(`${name}: nothing is wider than the page`), await fits(page));
      if (phone) check(n(`${name}: every control is a target of 44px, and its middle is reached`), [await small(page), await covered(page)], [[], []]);
    }
    // Where a name in the last line of the words stands over a button of the row under them, the button has all of its 44 pixels, and the name what is left: what a finger hits at each pixel of the two
    // (maintenance task 101; until then a name took 15 of the 44 from the heart under it).
    if (phone) {
      await go(page, '.rz-feedtabs a:has-text("Everyone")');
      const reach = await page.evaluate(() => {
        const found = [];
        for (const act of document.querySelectorAll('ul.rz-posts .rz-post-act')) {
          act.scrollIntoView({ block: 'center' });
          const b = act.getBoundingClientRect(), name = [...document.querySelectorAll('ul.rz-posts a.rz-at')].find((a) => { const r = a.getBoundingClientRect(); return r.left < b.right && r.right > b.left && r.top < b.bottom && r.bottom > b.top; });
          if (!name) continue;
          const rows = (r, e, x) => [...Array(Math.round(r.height)).keys()].filter((y) => e.contains(document.elementFromPoint(x + .5, r.top + y + .5))).length;
          const n = name.getBoundingClientRect(), x = Math.round(Math.max(n.left, b.left) + (Math.min(n.right, b.right) - Math.max(n.left, b.left)) / 2);
          found.push([name.textContent, act.matches('button') ? 'heart' : 'bubble', `${rows(b, act, x)} of ${Math.round(b.height)}`, `${rows(n, name, x)} of ${Math.round(n.height)}`]);
        }
        scrollTo(0, 0);
        return found;
      });
      check(n('a name over a button takes nothing of it'), [reach.length > 0, reach.filter(([, , button]) => button !== '44 of 44'), reach.filter(([, , , name]) => parseInt(name) < 24)], [true, [], []]);
      console.error(`${width}: a name over a button, the pixels of each that a finger reaches: ${JSON.stringify(reach)}`);
    }
    // A name opens that player's page, whose way back is the tab.
    page.asked.length = 0;
    await go(page, `${maren} .rz-at:text-is("@Brannock")`);
    check(n('a name opens his page, with no referrer'), [await page.$eval('h1', (h) => h.textContent), page.asked[0][1], page.asked[0][2], await words(page, '.rz-wayout')], ['Knight Brannock', 'bio.php?char=6&from=feed', '', ["The Crier's Board"]]);
    check(n('his page has what he said, the names in it too'), await words(page, '.rz-post-replies, ul.rz-posts > li .rz-at'), []);
    await go(page, '.rz-wayout');
    await go(page, '.rz-wayout');
    // The list in the three boxes: the feed's, a place's and a reply's.
    const talk = async (where) => {
      if (where === 'village') return;
      if (where === 'inn') { await page.click('a[href^="inn.php"]'); await page.waitForSelector('a[href*="op=converse"]'); await go(page, 'a[href*="op=converse"]'); return; }
      await go(page, phone ? tab : button);
    };
    for (const where of ['village', 'inn', 'feed', 'reply']) {
      await talk(where);
      const field = where === 'reply' ? `${at('Is it true that @Hespera has nine dragons?')} input[name=reply]` : box;
      if (where === 'reply') await press(page, `${at('Is it true that @Hespera has nine dragons?')} details.rz-post-reply > summary`);
      await press(page, field);
      await page.waitForFunction((name) => document.activeElement.name === name, where === 'reply' ? 'reply' : 'insertcommentary');
      page.asked.length = 0;
      await page.keyboard.type('Who has a lantern? @Br');
      await opens(page);
      await page.waitForFunction(() => [...document.querySelectorAll('.rz-atlist img')].every((i) => i.complete));
      if (where === 'inn') await shot(page, `inn-${width}`);
      await shot(page, `writing-${where}-${width}`);
      const shown = await list(page);
      check(n(`${where}: the list, its rows 44px high, the first one chosen, right under the box`), { all: shown.all, rows: shown.rows, heights: shown.heights, chosen: shown.chosen, faces: shown.faces, under: shown.under, left: shown.left }, { all: 1, rows: BR, heights: [44], chosen: [BR[0]], faces: true, under: 6, left: 0 });
      check(n(`${where}: in sight, over the bar, with the box`), [shown.inside, shown.field, shown.reached, await fits(page)], [true, true, true, true]);
      check(n(`${where}: what a screen reader is told`), shown.heard, { role: 'combobox', expanded: 'true', controls: true, active: BR[0], list: 'listbox Players off', rows: ['option'], says: '2 players' });
      if (phone) check(n(`${where}: every control is a target of 44px`), await small(page), []);
      check(n(`${where}: one question, a POST that names nobody in its address`), page.asked.filter(([, url]) => url.includes('chatfeed')).map(([method, url, , body]) => [method, url, new URLSearchParams(body).get('names')]), [['POST', 'chatfeed.php', 'Br']]);
      await press(page, '.rz-atlist li:nth-child(2)');
      check(n(`${where}: a press or a tap takes one, and the box keeps the focus`), [await held(page), await closed(page)], [['Who has a lantern? @Brienne ', 28], true]);
      if (where !== 'reply') check(n(`${where}: the preview has it, as plain words`), await page.evaluate(() => [document.getElementById('previewtextinsertcommentary').textContent.trim(), document.querySelectorAll('#previewtextinsertcommentary a, #previewtextinsertcommentary .rz-at').length]), ['Yeoman Rowan says, "Who has a lantern? @Brienne "', 0]);
      if (where === 'inn') {
        await page.goto(base + 'badnav.php');
        check(n('the inn: the name in a reply'), await words(page, '.rz-post-replies .rz-comment-text'), ['Ask @Rowan. He was in it at noon.']);
        await page.fill(box, '');
        await shot(page, `inn-page-${width}`);
        if (phone) check(n('the inn: every control is a target of 44px, and its middle is reached'), [await small(page), await covered(page)], [[], []]);
      }
    }
    check(n('no message in the console'), page.messages, []);
    await page.context().close();
  }

  if (parts.includes('keys')) {
    const page = await open('NameRowan', 1366), type = (text) => page.keyboard.type(text), key = (name) => page.keyboard.press(name);
    const fresh = async (text) => { await page.fill(box, ''); await page.focus(box); await type(text); };
    await go(page, button);
    await fresh('Ho @br');
    await opens(page);
    const through = [];
    for (const name of ['ArrowDown', 'ArrowDown', 'ArrowUp', 'ArrowUp', 'ArrowUp']) { await key(name); through.push((await list(page)).chosen[0].split(' ')[1]); }
    check('the arrows go through it and round', [through, await held(page)], [['Brienne', 'Brannock', 'Brienne', 'Brannock', 'Brienne'], ['Ho @br', 6]]);
    check('the box says which one is chosen', (await list(page)).heard.active, BR[1]);
    await key('Enter');
    check('Enter takes it and posts nothing', [await held(page), await closed(page), page.url()], [['Ho @Brienne ', 12], true, base + 'feed.php']);
    await type('and @BRAN');
    await opens(page);
    check('one that fits alone', [(await list(page)).rows, (await list(page)).heard.says], [[BR[0]], '1 player']);
    await key('Tab');
    check('Tab takes it, and the box keeps the focus', await held(page), ['Ho @Brienne and @Brannock ', 26]);
    await type('@Ma');
    await opens(page);
    await key('Escape');
    check('Escape closes it and changes nothing', [await held(page), await closed(page)], [['Ho @Brienne and @Brannock @Ma', 29], true]);
    await type('r');
    await opens(page);
    await key('Shift+Tab');
    check('without the focus it is closed', [await page.evaluate(() => document.activeElement.id !== 'inputinsertcommentary'), await closed(page)], [true, true]);
    await fresh('Well met, @Brannock. @Ma');
    await opens(page);
    for (let n = 0; n < 4; n++) await key('ArrowLeft');
    await page.waitForFunction(() => !document.querySelector('.rz-atlist'));
    holds('with the caret out of the name it is closed', await closed(page));
    await key('End');
    // Nothing that is no name has a list, and no question is asked.
    page.asked.length = 0;
    for (const text of ['@', 'somebody@ro', '`@ro', 'Ho @ ro', '@zzz']) { await fresh(text); await page.waitForTimeout(450); check(`no list for ${text}`, await list(page), null); }
    check('and only a name is asked for', page.asked.filter(([, url]) => url.includes('chatfeed')).map(([, , , body]) => new URLSearchParams(body).get('names')), ['zzz']);
    await fresh('`2@ro');
    await page.waitForTimeout(450);
    check('the reader is not in it', await list(page), null);
    await fresh('`2@mar');
    await opens(page);
    await key('Enter');
    check('after a color', await held(page), ['`2@Maren ', 9]);
    // In the middle of a line: what stood of the name goes, and the space that is there is the one.
    await fresh('Ho @Brxx there');
    for (let n = 0; n < 8; n++) await key('ArrowLeft');
    await key('Backspace'); await type('r');
    await opens(page);
    await key('Enter');
    check('in the middle of a line', await held(page), ['Ho @Brannock there', 13]);
    // Keys that come before the answer: the list has what fits still, and Enter without one posts.
    await page.route('**/chatfeed.php', async (route) => { await new Promise((done) => setTimeout(done, 500)); await route.continue(); });
    await fresh('Ho @Br');
    await page.waitForTimeout(350);
    await type('i');
    await page.waitForTimeout(450);
    check('an answer that comes late is thrown away', await list(page), null);
    await opens(page);
    check('and the last one stands', (await list(page)).rows, [BR[1]]);
    await key('Backspace');
    check('meanwhile the list has what fits', (await list(page)).rows, [BR[1]]);
    await key('Escape');
    await page.waitForTimeout(900);
    holds('after Escape no answer opens it', await closed(page));
    await fresh('Ho @Bran');
    await page.waitForTimeout(250);
    await page.focus('.rz-feedtabs a');
    await page.waitForTimeout(700);
    holds('nor one for a box that was left', await closed(page));
    await page.unroute('**/chatfeed.php');
    // Any other answer is none.
    for (const [how, does] of [['a refusal', (route) => route.fulfill({ status: 429, headers: { 'Retry-After': '9' }, contentType: 'application/json', body: '{"error":"Too soon."}' })], ['another page', (route) => route.fulfill({ status: 200, contentType: 'text/html', body: '<p>x</p>' })], ['no network', (route) => route.abort()], ['nobody', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: '{"names":[],"words":{}}' })]]) {
      await page.route('**/chatfeed.php', does);
      await fresh('Ho @Br');
      await page.waitForTimeout(450);
      check(`${how}: no list`, [await list(page), await held(page)], [null, ['Ho @Br', 6]]);
      await page.unroute('**/chatfeed.php');
    }
    // The box's 280 letters.
    const put = async (length) => { await page.fill(box, 'x'.repeat(length - 4) + ' @B'); await page.focus(box); await key('End'); await type('r'); await opens(page); await key('Enter'); return (await held(page))[0].length; };
    check('within 280 letters: with the space, without it, and not at all', [await put(273), await put(274), await put(275)], [280, 280, 275]);
    // Enter with no list open posts.
    await fresh('Who has a lantern? @Br');
    await opens(page);
    await key('Enter');
    await Promise.all([page.waitForNavigation(), key('Enter')]);
    check('and with none open Enter posts', [(await words(page, 'ul.rz-posts > li.rz-post:first-child > .rz-comment-body > .rz-comment-text')), await page.$$eval('ul.rz-posts > li.rz-post:first-child .rz-at', (all) => all.map((a) => a.textContent))], [['Who has a lantern? @Brannock'], ['@Brannock']]);
    check('no message of the page\'s own in the console', page.messages.filter((m) => !/Failed to load resource/.test(m)), []);
    await page.context().close();
  }

  if (parts.includes('rest')) {
    // A closed place: the clan's hall, and the Hunter's Lodge.
    const page = await open('NameRowan', 390);
    for (const [name, link] of [["the clan's hall", 'a[href^="clan.php"]'], ["the Hunter's Lodge", 'a[href^="lodge.php"]']]) {
      await go(page, link);
      if (!await page.$(box)) await go(page, '.rz-main a[href*="clan.php"]');
      page.asked.length = 0;
      await page.fill(box, '');
      await page.focus(box);
      await page.keyboard.type('Ho @Br');
      await page.waitForTimeout(500);
      check(`${name}: no list, no question, and the box is a box`, [await list(page), page.asked.filter(([, url]) => url.includes('chatfeed')).length, await page.getAttribute(box, 'role')], [null, 0, null]);
      await page.keyboard.type('annock!');
      await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
      check(`${name}: the name is plain words`, [(await words(page, 'ul.rz-posts > li.rz-post:first-child > .rz-comment-body > .rz-comment-text')), await page.$$eval('.rz-posts .rz-at', (all) => all.length)], [['Ho @Brannock!'], 0]);
      await page.goto(base + 'badnav.php');
      await go(page, 'a[href^="village.php"]');
    }
    check('no message in the console', page.messages, []);
    await page.context().close();
    // Without fetch, and without a script: a name is typed whole, and calls as well.
    for (const [how, options, before] of [['without fetch', {}, () => { delete window.fetch; }], ['without a script', { javaScriptEnabled: false }, null]]) {
      const bare = await open('NameMaren', 390, options, before);
      await go(bare, tab);
      await bare.fill(box, `Ho @rowan, ${how}.`);
      await bare.focus(box);
      await bare.waitForTimeout(400);
      if (!before) check(`${how}: no list`, await bare.$('.rz-atlist'), null);
      else check(`${how}: no list, and the box is a box`, [await bare.$('.rz-atlist'), await bare.getAttribute(box, 'role')], [null, null]);
      await Promise.all([bare.waitForNavigation(), bare.keyboard.press('Enter')]);
      check(`${how}: the name is a link`, [await bare.textContent('ul.rz-posts > li.rz-post:first-child .rz-at'), await bare.getAttribute('ul.rz-posts > li.rz-post:first-child .rz-at', 'href')], ['@rowan', 'bio.php?char=4&from=feed']);
      check(`${how}: no message in the console`, bare.messages, []);
      await bare.context().close();
    }
    // What comes in by itself in Replies says so, and the link in it works.
    const rowan = await open('NameRowan', 390), maren = await open('NameMaren', 1366);
    await go(rowan, tab);
    await go(rowan, '.rz-feedtabs a:has-text("Replies")');
    await rowan.clock.install();
    await rowan.reload();
    const chair = at('Who took my chair?');
    await go(maren, button);
    await maren.click(`${chair} details.rz-post-reply > summary`);
    await maren.fill(`${chair} input[name=reply]`, 'It was @Rowan.');
    await go(maren, `${chair} details.rz-post-reply button`);
    for (let n = 0; n < 4 && !(await words(rowan, `${chair} .rz-post-replies .rz-comment-text`)).includes('It was @Rowan.'); n++) { await rowan.clock.runFor(15100); await new Promise((done) => setTimeout(done, 3500)); }
    check('a reply that comes in says "Named you", and its name is a link', [await words(rowan, `${chair} .rz-post-replies .rz-comment-text`), await words(rowan, `${chair} .rz-named-when`), await rowan.$$eval(`${chair} .rz-post-replies .rz-at`, (all) => all.length)], [['Ask @Rowan. He was in it at noon.', 'It was @Rowan.'], ['15m · Named you', 'just now · Named you'], 2]);
    check('no message in the console of either', [rowan.messages, maren.messages], [[], []]);
  }
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(steps));
})().catch((error) => { console.error(error); process.exit(1); });
