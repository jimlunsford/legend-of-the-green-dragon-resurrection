// Maintenance task 99: Moderation in Chromium, pressed as a staff member presses it. Run by moderation.py, which installs the game, prepares the accounts and serves it
// (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node moderation.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const [base, out] = process.argv.slice(2);
const SHOTS = process.env.RZ_SHOTS || '';
const WIDTHS = [320, 390, 768, 1366];
// The parts to run: the widths, "bar", "keys" and "bare"; all of them unless RZ_PARTS names some. Each can have a game of its own, so they can run at the same time.
const parts = process.env.RZ_PARTS ? process.env.RZ_PARTS.split(',') : [...WIDTHS.map(String), 'bar', 'keys', 'bare'];
const TABS = { reported: 'moderate.php', said: 'moderate.php?op=said', pages: 'moderate.php?op=pages', record: 'moderate.php?op=audit' };
const steps = [];
const check = (step, found, wanted) => { steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found }); if (process.env.RZ_LOUD) { const { ok } = steps[steps.length - 1]; console.error(ok ? 'ok  ' : 'FAIL', Math.round(process.uptime()), step, ok ? '' : JSON.stringify(found)); } };
const holds = (step, found) => check(step, found, true);

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const go = async (page, selector) => Promise.all([page.waitForNavigation(), typeof selector === 'string' ? page.click(selector) : selector()]);
  const open = async (width, options = {}) => {
    const context = await browser.newContext({ viewport: { width, height: width < 600 ? 844 : 900 }, deviceScaleFactor: 2, ...options });
    const page = await context.newPage();
    // A refused press answers with its status, which Chromium writes there itself.
    page.on('console', (m) => { if (!/status of 400/.test(m.text())) messages.push(`${page.url().replace(base, '')}: ${m.text()}`); });
    page.on('pageerror', (e) => messages.push(`${page.url().replace(base, '')}: ${e}`));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', 'CrawlAdmin');
    await page.fill('input[name=password]', 'Synthetic crawl admin password');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    if ((await page.textContent('h1')).includes('Corrupted')) await go(page, '.rz-main a');
    // From here on every address is one the page before it allowed.
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': '1' });
    return page;
  };
  const shot = async (page, name) => { if (SHOTS) await page.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage: true }); };
  const fits = (page) => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth && ![...document.querySelectorAll('.rz-content *')].some((e) => { const r = e.getBoundingClientRect(); return r.width && !e.closest('.rz-sr, [hidden]') && getComputedStyle(e).position !== 'absolute' && r.right > document.querySelector('.rz-content').getBoundingClientRect().right + 1; }));
  // Each control of the page's own part that is smaller than a finger; a name in a line of the talk is the text's own, and a box that ticks is its label.
  const small = (page) => page.$$eval('.rz-main a, .rz-main button, .rz-main summary, .rz-main input:not([type=hidden]):not([type=checkbox]), .rz-main select, .rz-main label:has(input[type=checkbox])', (all) => all.filter((e) => {
    const r = e.getBoundingClientRect();
    return r.width && !e.closest('[aria-hidden=true]') && !e.matches('.rz-comment-name, .rz-skip, .rz-poweredby a') && (r.width < 43.5 || r.height < 43.5);
  }).map((e) => `${e.textContent.trim().slice(0, 30) || e.className} ${Math.round(e.getBoundingClientRect().width)}x${Math.round(e.getBoundingClientRect().height)}`));
  const words = (page, selector) => page.$$eval(selector, (all) => all.filter((e) => e.getBoundingClientRect().width).map((e) => e.textContent.replace(/\s+/g, ' ').trim()));
  const here = (page) => page.url().replace(base, '').split('#')[0];
  const focused = (page) => page.evaluate(() => document.activeElement.value || document.activeElement.textContent.trim() || document.activeElement.name || '');
  const row = (name) => `.rz-modrows > li:has(.rz-modhead > b:text-is("${name}"))`;

  for (const width of WIDTHS.filter((w) => parts.includes(String(w)))) {
    const page = await open(width), phone = width <= 600, n = (step) => `${width}: ${step}`;
    await page.goto(base + 'superuser.php');
    await shot(page, `home-${width}`);
    holds(n('Staff Home: nothing is wider than the page'), await fits(page));
    check(n('Staff Home: what was reported, and its way'), await page.$eval('.rz-srow:has(b:text-is("Reported by Players"))', (r) => [r.querySelector('small').textContent.replace(/\d+ (hour|minute)s?( \d+ minutes?)?/, 'T'), r.querySelector('.rz-count').textContent, r.querySelector('a.button').getAttribute('href').split('?')[0]]).catch(String), ['The oldest came T ago.', '3', 'moderate.php']);
    for (const [tab, address] of Object.entries(TABS)) {
      await page.goto(base + address);
      await shot(page, `${tab}-${width}`);
      check(n(`${tab}: the title, the tabs, the one that is open`), [await words(page, 'h1'), await words(page, '.rz-modtabs a'), (await page.$$eval('.rz-modtabs a[aria-current]', (all) => all.map((a) => a.querySelector('span').textContent)))], [['Moderation'], ['Reported 3', 'Everything Said', "Players' Pages", 'Record'], [{ reported: 'Reported', said: 'Everything Said', pages: "Players' Pages", record: 'Record' }[tab]]]);
      holds(n(`${tab}: nothing is wider than the page`), await fits(page));
      if (phone) check(n(`${tab}: every control is a target of 44px`), await small(page), []);
    }
    // Two lines ticked, as in the drawing.
    await page.goto(base + TABS.said);
    for (const words of ['WWW dot cheap', 'Ask me.']) await page.check(`.rz-mrow:has-text("${words}") input`);
    await shot(page, `said-ticked-${width}`);
    holds(n('said, two lines ticked: nothing is wider than the page'), await fits(page));
    if (phone) check(n('said, two lines ticked: every control is a target of 44px'), await small(page), []);
    check(n('the tabs: two and two on a phone, in a line on a desktop'), await page.$$eval('.rz-modtabs a', (all) => new Set(all.map((a) => Math.round(a.getBoundingClientRect().top))).size), phone ? 2 : 1);
    // What opens in a row, a line's and a page's, both at once.
    await page.goto(base + TABS.reported);
    for (const name of ['Knight Wystan', 'Duke Garrick']) await page.click(`${row(name)} .rz-modopen > summary`);
    await shot(page, `takedown-${width}`);
    check(n('"Take It Down" opens in place of the other buttons'), await words(page, `${row('Knight Wystan')} .rz-modacts :is(summary, button, a)`), ['Take It Down', 'Cancel']);
    check(n('the box as wide as its row, filled in'), await page.$eval(`${row('Duke Garrick')}`, (r) => { const body = r.querySelector('.rz-modbody').getBoundingClientRect(), box = r.querySelector('.rz-modask').getBoundingClientRect(); return [Math.abs(body.width - box.width) < 2, r.querySelector('input[name=why]').value, [...r.querySelectorAll('.rz-modtick')].map((l) => l.textContent.trim())]; }), [true, "It broke the game's rules.", ['The motto', 'The words', 'The links']]);
    holds(n('nothing is wider than the page with both open'), await fits(page));
    if (phone) check(n('what opened: every control is a target of 44px'), await small(page), []);
    // The dots of a row.
    await page.goto(base + TABS.pages);
    for (const name of ['Duke Garrick', 'Yeoman Rowan']) {
      await page.click(`${row(name)} .rz-moddots > summary`);
      check(n(`the dots of ${name}`), await words(page, `${row(name)} .rz-post-menu a`), ['Their Page', 'Their Account', 'Ban']);
      holds(n(`their menu stands on the page`), await page.$eval(`${row(name)} .rz-post-menu`, (m) => { const r = m.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && document.documentElement.scrollWidth <= innerWidth; }));
    }
    await shot(page, `dots-${width}`);
    if (phone) check(n('the dots: every control is a target of 44px'), await small(page), []);
    // From a post's dots, at a place and on the feed: a page of its own.
    for (const [where, address, says] of [['a place', 'village.php', 'Buy my swords'], ['the feed', 'feed.php', 'How do I get past']]) {
      await page.goto(base + address);
      const post = `ul.rz-posts > li:has-text("${says}")`;
      await page.click(`${post} .rz-post-top .rz-post-more > summary`);
      await go(page, () => page.click(`${post} > .rz-comment-body > .rz-post-top button[name=removecomment]`));
      await shot(page, `ask-${where.split(' ').pop()}-${width}`);
      check(n(`from ${where}: a page of its own, the box and the way back`), [await words(page, 'h1'), await words(page, '.rz-modask :is(label, button, a)')], [['Take Down a Post'], ['Why? The player reads this.', 'Ban them for 3 days too', 'Take It Down', 'Cancel']]);
      holds(n(`from ${where}: nothing is wider than the page`), await fits(page));
      if (phone) check(n(`from ${where}: every control is a target of 44px`), (await small(page)).filter((e) => !/^(Skip|Story)/.test(e)), []);
      await go(page, '.rz-modask a:text-is("Cancel")');
      check(n(`from ${where}: Cancel leads back, and nothing was changed`), [here(page).split('?')[0], await page.$$eval(post, (all) => all.length)], [address, 1]);
    }
    await page.context().close();
  }

  if (parts.includes('keys')) {
    const page = await open(1366);
    await page.goto(base + TABS.reported);
    const wystan = row('Knight Wystan'), garrick = row('Duke Garrick');
    await page.focus(`${wystan} .rz-modopen > summary`);
    await page.keyboard.press('Enter');
    await page.waitForTimeout(50);
    check('keys: Enter opens the box, which has the focus', await focused(page), "It broke the game's rules.");
    const through = [];
    for (let i = 0; i < 3; i++) { await page.keyboard.press('Tab'); through.push(await page.evaluate(() => document.activeElement.name || document.activeElement.textContent.trim())); }
    check('keys: then the ban, "Take It Down" and Cancel', through, ['ban', 'Take It Down', 'Cancel']);
    await page.keyboard.press('Enter');
    check('keys: Cancel closes it where it stands, and the focus is back', [await page.$eval(`${wystan} .rz-modopen`, (d) => d.open), await page.evaluate(() => document.activeElement.matches('.rz-modopen > summary')), here(page)], [false, true, 'moderate.php']);
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await page.keyboard.press('Tab');
    check('keys: the dots open with Enter and are gone through with Tab', await focused(page), 'Their Page');
    await page.keyboard.press('Escape');
    check('keys: Escape closes them, and the focus is on them', [await page.$eval(`${wystan} .rz-moddots`, (d) => d.open), await page.evaluate(() => document.activeElement.matches('.rz-moddots > summary'))], [false, true]);
    // A part has to be ticked; what was typed is kept, and the page opens at it.
    await page.click(`${garrick} .rz-modopen > summary`);
    await page.waitForTimeout(50);
    check('keys: a page\'s box has the focus at its first part', await page.evaluate(() => document.activeElement.name), 'part[motto]');
    await page.fill(`${garrick} input[name=why]`, '  ');
    await go(page, `${garrick} .rz-modask button`);
    check('a refusal keeps what was typed, says what is wrong under each box, and stands open', [await page.$eval(`${garrick} .rz-modopen`, (d) => d.open), await page.$eval(`${garrick} input[name=why]`, (i) => i.value), await words(page, `${garrick} .rz-modwrong`), await words(page, '.rz-srefused a')], [true, '  ', ['Tick what to take down.', 'Say why. The player reads this.'], ['What to take down,', 'Why.']]);
    await shot(page, 'refused-1366');
    await page.check(`${garrick} input[name="part[links]"]`);
    await page.fill(`${garrick} input[name=why]`, 'No lists of names.');
    await go(page, `${garrick} .rz-modask button`);
    check('a part taken down: what the page says, and the row that is gone', [await words(page, '.rz-donenote'), await page.$$eval(garrick, (all) => all.length), await words(page, '.rz-modtabs .rz-badge')], [['Taken down. A letter tells Duke Garrick why.'], 0, ['2']]);
    await go(page, `${row('Yeoman Corwin')} button:text-is("Keep It")`);
    check('"Keep It"', [await words(page, '.rz-donenote'), await words(page, '.rz-modtabs .rz-badge')], [['Kept. Its reports are closed.'], ['1']]);
    // Everything Said: how many are ticked, on the button.
    await page.goto(base + TABS.said);
    await page.click('.rz-mrow:has-text("WWW dot cheap") .rz-comment-text');
    await page.click('.rz-mrow:has-text("Ask me.") input');
    check('the button says how many are ticked', await words(page, '.rz-ssave button'), ['Take Down 2', 'Take Down and Ban']);
    await shot(page, 'said-ticked-1366');
    await go(page, '.rz-ssave button:text-is("Take Down and Ban")');
    check('two lines and a ban, in one line', await words(page, '.rz-donenote'), ['2 lines are taken down. A letter tells Knight Wystan why. Knight Wystan is banned for 3 days.']);
    await page.goto(base + TABS.pages);
    await go(page, `${row('Farmboy Oswin')} button`);
    check('"Let Them Write Again"', [await words(page, '.rz-donenote'), await page.$$eval(row('Farmboy Oswin'), (all) => all.length)], [['Farmboy Oswin can write a motto again. A letter tells them so.'], 0]);
    await page.goto(base + TABS.record);
    await shot(page, 'record-after-1366');
    await go(page, `${row('Knight Wystan')} >> nth=0 >> button`);
    check('"Put It Back"', await words(page, '.rz-donenote'), ['Back in its place. A letter tells Knight Wystan.']);
    await page.context().close();
  }

  // Everything Said's bar, with more lines than a screen holds: the box that asks why stands in it, in sight, as soon as a line is ticked.
  if (parts.includes('bar')) {
    const LINES = TABS.said + '&area=waiting', TICK = '.rz-mrow input[type=checkbox]';
    for (const [width, scripts] of [[320, true], [320, false], [390, true], [390, false], [1366, true], [1366, false]]) {
      const page = await open(width, { javaScriptEnabled: scripts }), n = (step) => `the bar at ${width}${scripts ? '' : ', without scripts'}: ${step}`;
      // Where the box and the buttons stand on the screen, and whether anything lies over them.
      const bar = () => page.evaluate(() => {
        const seen = (e) => { if (!e || !e.checkVisibility()) return null; const r = e.getBoundingClientRect(), at = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2); return { top: r.top, bottom: r.bottom, width: r.width, whole: r.top >= 0 && r.bottom <= innerHeight && r.left >= 0 && r.right <= innerWidth && (at === e || e.contains(at)) }; };
        const box = seen(document.querySelector('#rz-why')), label = seen(document.querySelector('label[for=rz-why]')), buttons = [...document.querySelectorAll('.rz-ssave button')].map(seen);
        return { box: box && box.whole, label: label && label.whole, buttons: buttons.map((b) => b.whole), row: new Set(buttons.map((b) => Math.round(b.top))).size === 1, over: box && box.bottom <= Math.min(...buttons.map((b) => b.top)), narrow: box && box.width <= 640 };
      });
      const all = { box: true, label: true, buttons: [true, true], row: true, over: true, narrow: true }, none = { box: null, label: null, buttons: [true, true], row: true, over: null, narrow: null };
      // At 320 the two buttons may stand one over the other.
      const stands = async () => { const found = await bar(); return width === 320 ? { ...found, row: true } : found; };
      // Whether what has the focus is behind the bar, or off the screen.
      const behind = () => page.evaluate(() => { const e = document.activeElement, r = e.getBoundingClientRect(); return e.closest('.rz-ssave') ? r.bottom > innerHeight + 1 : e.closest('form')?.querySelector('.rz-ssave') ? r.bottom > document.querySelector('.rz-ssave').getBoundingClientRect().top + 1 || r.top < -1 : false; });
      await page.goto(base + LINES);
      check(n('25 lines of 36 are on the page'), await page.$$eval(TICK, (all) => all.length), 25);
      check(n('with nothing ticked the box is not there'), await stands(), none);
      const low = await page.$eval('.rz-ssave', (e) => Math.round(e.getBoundingClientRect().height));
      await page.check(`${TICK} >> nth=0`);
      check(n('the first line ticked: the box over the buttons, on the screen'), await stands(), all);
      await shot(page, `bar-${width}${scripts ? '' : '-bare'}`);
      if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `bar-${width}${scripts ? '' : '-bare'}-screen.png`) });
      holds(n('nothing is wider than the page'), await fits(page));
      if (width <= 600) check(n('every control is a target of 44px'), await small(page), []);
      // Through every line, back and forth, by the keyboard: the box of the line, its name and its Ban.
      const hidden = [], through = await page.$$eval('.rz-mrows a, .rz-mrows input', (all) => all.length) + 3;
      await page.focus(`${TICK} >> nth=0`);
      for (const key of ['Tab', 'Shift+Tab']) for (let i = 0; i < through; i += 1) { await page.keyboard.press(key); if (await behind()) hidden.push(`${key} ${i}`); }
      check(n('what gets the focus is never behind it'), hidden, []);
      if (scripts) {
        // A line at the very edge of the low bar, ticked with the mouse: the bar grows, and the line stays over it.
        await page.uncheck(`${TICK} >> nth=0`);
        const line = '.rz-mrow >> nth=12';
        await page.$eval(line, (li) => scrollBy({ top: li.getBoundingClientRect().bottom - document.querySelector('.rz-ssave').getBoundingClientRect().top, behavior: 'instant' }));
        const at = await page.$eval('.rz-mrow:nth-of-type(13) .rz-comment-text', (e) => { const r = e.getBoundingClientRect(); return [r.x + 4, r.y + 6]; });
        await page.mouse.click(...at);
        check(n('a line ticked at its edge stays in sight'), await page.$eval('.rz-mrow:has(:checked)', (li) => li.getBoundingClientRect().bottom <= document.querySelector('.rz-ssave').getBoundingClientRect().top + 1), true);
        for (let i = 0; i < 12; i += 1) await page.check(`${TICK} >> nth=${i}`);
        await page.uncheck(`${TICK} >> nth=12`);
        check(n('twelve ticked'), [await words(page, '.rz-ssave button'), await stands()], [['Take Down 12', 'Take Down and Ban'], all]);
        holds(n('twelve ticked: nothing is wider than the page'), await fits(page));
        for (let i = 1; i < 12; i += 1) await page.uncheck(`${TICK} >> nth=${i}`);
      }
      await page.uncheck(`${TICK} >> nth=0`);
      check(n('unticked again it is gone, and the bar is as it was'), [await stands(), await page.$eval('.rz-ssave', (e) => Math.round(e.getBoundingClientRect().height))], [none, low]);
      await page.check(`${TICK} >> nth=0`);
      await page.fill('#rz-why', '');
      await go(page, `.rz-ssave button >> nth=0`);
      check(n('an empty reason: the box is there with what is wrong, and the line ticked'), [await stands(), await words(page, '.rz-ssave .rz-modwrong'), await page.$$eval(`${TICK}:checked`, (all) => all.length)], [all, ['Say why. The player reads this.'], 1]);
      holds(n('what is wrong is on the screen'), await page.$eval('#rz-why-wrong', (e) => { const r = e.getBoundingClientRect(); return r.top >= 0 && r.bottom <= innerHeight; }));
      if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `bar-refused-${width}${scripts ? '' : '-bare'}-screen.png`) });
      hidden.length = 0;
      await page.focus(`${TICK} >> nth=0`);
      for (let i = 0; i < through; i += 1) { await page.keyboard.press('Tab'); if (await behind()) hidden.push(`Tab ${i}`); }
      check(n('refused: what gets the focus is never behind it'), hidden, []);
      await page.uncheck(`${TICK} >> nth=0`);
      check(n('refused, and nothing ticked: it stays there'), await stands(), all);
      await page.click('.rz-srefused a');
      check(n('the way to it from the top'), [await page.evaluate(() => document.activeElement.id), await stands()], ['rz-why', all]);
      await page.context().close();
    }
  }

  if (parts.includes('bare')) {
    const page = await open(390, { javaScriptEnabled: false });
    await page.goto(base + TABS.reported);
    const garrick = row('Duke Garrick');
    await page.click(`${garrick} .rz-modopen > summary`);
    await shot(page, 'bare-390');
    check('without scripts: "Take It Down" opens its box', await words(page, `${garrick} .rz-modacts :is(summary, button, a)`), ['Take It Down', 'Cancel']);
    await go(page, `${garrick} .rz-modask a`);
    check('without scripts: Cancel leads to the page as it was', [here(page).replace(/\?c=[0-9-]+$/, ''), await page.$eval(`${garrick} .rz-modopen`, (d) => d.open), await page.isVisible(`${garrick} button:text-is("Keep It")`)], ['moderate.php', false, true]);
    // Back at the row, by the address it has, without a way round: on Reported the last row, on Players' Pages too.
    for (const [tab, name] of [['reported', 'Yeoman Corwin'], ['pages', 'Yeoman Rowan']]) {
      const at = `${row(name)}:has(.rz-modopen)`;
      await page.goto(base + TABS[tab]);
      const id = await page.$eval(at, (li) => li.id);
      await page.click(`${at} .rz-modopen > summary`);
      const answers = [];
      const note = (r) => { if (r.request().isNavigationRequest()) answers.push(r.status()); };
      page.on('response', note);
      // Without the header that lets every request of the crawl through: the game itself has to allow the address.
      await page.context().setExtraHTTPHeaders({});
      await go(page, `${at} .rz-modask a`);
      await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': '1' });
      page.off('response', note);
      check(`without scripts: Cancel leaves the staff member at the row, ${tab}`, [answers, here(page).replace(/[?&]c=[0-9-]+$/, ''), page.url().split('#')[1] === id, await page.$eval(at, (li) => { const r = li.getBoundingClientRect(); return scrollY > 0 && r.top >= 0 && r.bottom <= innerHeight; }), await page.$eval(`${at} .rz-modopen`, (d) => d.open)], [[200], TABS[tab], true, true, false]);
    }
    await page.goto(base + TABS.reported);
    await page.click(`${garrick} .rz-moddots > summary`);
    check('without scripts: the dots', await words(page, `${garrick} .rz-post-menu a`), ['Their Page', 'Their Account', 'Ban']);
    await page.goto(base + TABS.reported);
    await page.click(`${garrick} .rz-modopen > summary`);
    await page.check(`${garrick} input[name="part[motto]"]`);
    await go(page, `${garrick} .rz-modask button`);
    check('without scripts: a part is taken down', await words(page, '.rz-donenote'), ['Taken down. A letter tells Duke Garrick why.']);
    await page.goto(base + TABS.said);
    await page.check('.rz-mrow:has-text("WWW dot cheap") input');
    await go(page, '.rz-ssave button:text-is("Take Down")');
    check('without scripts: a line is taken down', await words(page, '.rz-donenote'), ['Taken down. A letter tells Knight Wystan why.']);
    await page.goto(base + 'feed.php');
    const post = 'ul.rz-posts > li:has-text("How do I get past")';
    // The bar at the bottom of a phone lies over what stands at the edge.
    await page.$eval(post, (li) => li.scrollIntoView({ block: 'center' }));
    await page.click(`${post} > .rz-comment-body > .rz-post-top .rz-post-more > summary`);
    await go(page, () => page.click(`${post} > .rz-comment-body > .rz-post-top button[name=removecomment]`));
    await go(page, '.rz-modask button');
    check('without scripts: from the feed, and back there', [here(page).split('?')[0], await words(page, '.rz-boardline'), await page.$$eval(post, (all) => all.length)], ['feed.php', ['Taken down. A letter tells Farmboy Oswin why.'], 0]);
    await page.context().close();
  }
  check('no message in the console', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
