// Maintenance task 98: a player's page and Edit Your Page in Chromium, played as a player plays them, by their links. Run by player_page.py, which installs the game, prepares the
// accounts and serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node player-page.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const [base, out] = process.argv.slice(2);
const SHOTS = process.env.RZ_SHOTS || '';
const WIDTHS = [320, 390, 768, 1366];
const HESPERA = 'bio.php?char=8', ROWAN = 'bio.php?char=4', EDIT = 'bio.php?op=edit';
// The parts to run: the widths, "keys" and "bare"; all of them unless RZ_PARTS names some. Each can have a game of its own, so they can run at the same time.
const parts = process.env.RZ_PARTS ? process.env.RZ_PARTS.split(',') : [...WIDTHS.map(String), 'keys', 'bare'];
const steps = [];
const check = (step, found, wanted) => { steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found }); if (process.env.RZ_LOUD) { const { ok } = steps[steps.length - 1]; console.error(ok ? 'ok  ' : 'FAIL', Math.round(process.uptime()), step, ok ? '' : JSON.stringify(found)); } };
const holds = (step, found) => check(step, found, true);

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const go = async (page, selector) => Promise.all([page.waitForNavigation(), page.click(selector)]);
  const open = async (login, width, options = {}) => {
    const context = await browser.newContext({ viewport: { width, height: width < 600 ? 844 : 900 }, deviceScaleFactor: 2, ...options });
    const page = await context.newPage();
    // A refused save answers with its status, which Chromium writes there itself.
    page.on('console', (m) => { if (!/status of 400/.test(m.text())) messages.push(`${page.url().replace(base, '')}: ${m.text()}`); });
    page.on('pageerror', (e) => messages.push(`${page.url().replace(base, '')}: ${e}`));
    page.asked = [];
    page.on('request', (r) => page.asked.push(r.url().replace(base, '')));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', login);
    await page.fill('input[name=password]', 'Synthetic crawl player password');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    if ((await page.textContent('h1')).includes('Corrupted')) await go(page, '.rz-main a');
    return page;
  };
  const shot = async (page, name) => { if (SHOTS) await page.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage: true }); };
  const fits = (page) => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  // Each control of the page's own part that is smaller than a finger. A name in a line of text and a link in the words are the text's own.
  const small = (page) => page.$$eval('.rz-main a, .rz-main button, .rz-main summary, .rz-main input:not([type=hidden]):not([type=radio]), .rz-main textarea, .rz-main label.rz-pickcard, .rz-tabbar a', (all) => all.filter((e) => {
    const r = e.getBoundingClientRect();
    return r.width && !e.closest('[aria-hidden=true]') && !e.matches('.rz-comment-name, .rz-skip, .rz-poweredby a') && (r.width < 44 || r.height < 43.5);
  }).map((e) => `${e.textContent.trim().slice(0, 30) || e.className} ${Math.round(e.getBoundingClientRect().width)}x${Math.round(e.getBoundingClientRect().height)}`));
  // A phone's fixed tabs cover the last pixels of a page: what is pressed is brought to the middle first.
  const pick = async (page, banner) => { const card = page.locator(`label:has(input[name=banner][value=${banner}])`); await card.evaluate((e) => e.scrollIntoView({ block: 'center' })); await card.click(); };
  const words = (page, selector) => page.$$eval(selector, (all) => all.map((e) => e.textContent.replace(/\s+/g, ' ').trim()));
  const here = (page) => page.url().replace(base, '');
  // One under the other, in this order.
  const falls = (page, selectors) => page.evaluate((all) => { const at = all.map((s) => document.querySelector(s)?.getBoundingClientRect().top ?? null); return at.every((top, n) => top !== null && (n === 0 || top >= at[n - 1])); }, selectors);
  const focused = (page) => page.evaluate(() => document.activeElement.textContent.trim() || document.activeElement.value || '');

  for (const width of WIDTHS.filter((w) => parts.includes(String(w)))) {
    const page = await open('FeedRowan', width), phone = width <= 600, n = (step) => `${width}: ${step}`;
    // From the village by the warriors' list: another's page.
    await page.goto(base + 'badnav.php');
    const village = await page.$eval('h1', (h) => h.textContent);
    await page.goto(base + HESPERA);
    await shot(page, `hers-${width}`);
    check(n('the title, the way back, the tabs'), [await words(page, 'h1'), await words(page, '.rz-wayout-label'), await words(page, '.rz-pagetabs a'), await words(page, '.rz-pagetabs a[aria-current]')], [['Baroness Hespera'], ['The Game'], ['Posts', 'Honors'], ['Posts']]);
    holds(n('the banner, the portrait, the motto, who they are, the words, the links, the counts, the tabs, the posts, the foot, one under the other'), await falls(page, ['.rz-cover', '.rz-profile-face', '.rz-profile-motto', '.rz-profile-line', '.rz-person-status', '.rz-profile-words', '.rz-profile-links', '.rz-counts', '.rz-pagetabs', 'ul.rz-posts', '.rz-talkfoot']));
    const over = await page.evaluate((width) => { const box = (s) => document.querySelector(s).getBoundingClientRect(), cover = box('.rz-cover'), face = box('.rz-profile-face'), acts = box('.rz-profile-acts'); return [face.top < cover.bottom && face.bottom > cover.bottom, width < 360 ? acts.top >= face.bottom : acts.left >= face.right, acts.top >= cover.bottom - 1, cover.width >= document.querySelector('.rz-profile').getBoundingClientRect().width - 1]; }, width);
    check(n(`the portrait stands over the banner's lower edge, the buttons ${width < 360 ? 'under' : 'beside'} it and never over the banner`), over, [true, true, true, true]);
    // The portrait stays where it is once the player is followed, whose button has the longer word.
    const beside = () => page.evaluate(() => { const box = (q) => document.querySelector(q).getBoundingClientRect(); return box('.rz-profile-acts').bottom <= box('.rz-profile-face').bottom + 1; });
    const first = await beside();
    await go(page, '.rz-profile-acts > button');
    await shot(page, `hers-followed-${width}`);
    check(n('followed: "Unfollow", and the buttons stand where they stood'), [(await words(page, '.rz-profile-acts > button'))[0], await beside(), await fits(page)], ['Unfollow', first, true]);
    await go(page, '.rz-profile-acts > button');
    await page.goto(base + HESPERA);
    check(n('the buttons'), [await words(page, '.rz-profile-acts > button, .rz-profile-acts > a'), await page.$eval('.rz-profile-acts > button', (b) => b.classList.contains('rz-button-primary'))], [['Follow', 'Send Mail'], true]);
    check(n('the banner is decoration, and both pictures are there'), await page.evaluate(() => [document.querySelector('.rz-cover img').getAttribute('alt'), ...[...document.querySelectorAll('.rz-cover img, .rz-profile-face')].map((i) => i.naturalWidth > 0)]), ['', true, true]);
    check(n('the pinned post first, with its line'), [(await words(page, 'ul.rz-posts > li:first-child .rz-post-from'))[0].replace(/\d+[mhd]$/, 'T'), (await words(page, 'ul.rz-posts .rz-post-from')).filter((line) => line.startsWith('Pinned')).length], ["Pinned · The Boar's Head Inn · T", 1]);
    holds(n('nothing is wider than the page'), await fits(page));
    if (phone) check(n('every control is a target of 44px'), await small(page), []);
    // The dots.
    await page.focus('.rz-profile-acts details > summary');
    await page.keyboard.press('Enter');
    await page.keyboard.press('Tab');
    const through = [await focused(page)];
    await page.keyboard.press('Tab');
    through.push(await focused(page));
    check(n('the dots open with Enter and are gone through with Tab'), through, ['Block Hespera', 'Report This Page']);
    await shot(page, `hers-menu-${width}`);
    holds(n('nothing is wider than the page with them open'), await fits(page));
    if (phone) check(n('their lines are targets of 44px'), await small(page), []);
    await page.keyboard.press('Escape');
    check(n('Escape closes them, and the focus is on them'), [await page.$eval('.rz-profile-acts details', (d) => d.open), await page.evaluate(() => document.activeElement.matches('.rz-profile-acts summary'))], [false, true]);
    // A heart and "See All" in place.
    const pinned = 'ul.rz-posts > li:first-child', heart = `${pinned} > .rz-comment-body > .rz-post-acts > button.rz-post-act`;
    const was = await page.$eval(heart, (b) => b.value.split(':')[0]);
    await page.click(heart);
    await page.waitForFunction(([s, v]) => document.querySelector(s).value.split(':')[0] !== v, [heart, was]);
    check(n('a heart changes in place'), [here(page).split('#')[0], was, await page.$eval(heart, (b) => b.value.split(':')[0])], [HESPERA, 'unlike', 'like']);
    await page.click(heart);
    await page.waitForFunction(([s, v]) => document.querySelector(s).value.split(':')[0] === v, [heart, was]);
    // Honors.
    await go(page, '.rz-pagetabs a:has-text("Honors")');
    await shot(page, `honors-${width}`);
    check(n('Honors: its address, its tiles, the news'), [here(page), (await words(page, '.rz-pagefacts dt'))[0], await words(page, '.rz-main h2'), await words(page, '.rz-lately-day')], [HESPERA + '&tab=honors', 'Dragon kills', ['Recent Accomplishments (and Defeats)'], ['Today', 'Yesterday']]);
    holds(n('Honors: nothing is wider than the page'), await fits(page));
    if (phone) check(n('Honors: every control is a target of 44px'), await small(page), []);
    // One's own, by the portrait in the frame.
    await page.$$eval('a.rz-me', (all) => all.find((a) => a.getBoundingClientRect().width > 0 && !a.closest('[aria-hidden=true]')).setAttribute('id', 'rz-look'));
    await go(page, '#rz-look');
    await shot(page, `mine-${width}`);
    check(n('one\'s own: its address, its one button, no dots'), [here(page), await words(page, '.rz-profile-acts a'), await page.$$eval('.rz-profile-acts details, .rz-profile-acts button', (all) => all.length)], [ROWAN, ['Edit Your Page'], 0]);
    holds(n('one\'s own: nothing is wider than the page'), await fits(page));
    if (phone) check(n('one\'s own: every control is a target of 44px'), await small(page), []);
    // Edit Your Page.
    await go(page, '.rz-profile-acts a');
    await page.waitForTimeout(150);
    await shot(page, `edit-${width}`);
    check(n('Edit Your Page: its address, its parts, the way back'), [here(page), await words(page, '.rz-editpage h2'), await words(page, '.rz-wayout-label')], [EDIT, ['Your Portrait', 'Your Banner', 'Your Words', 'Your Links'], ['Your Page']]);
    holds(n('Edit Your Page: nothing is wider than the page'), await fits(page));
    if (phone) check(n('Edit Your Page: every control is a target of 44px'), await small(page), []);
    check(n('Edit Your Page: the three that are earned say how, and can\'t be picked'), await page.$$eval('.rz-pickcard-shut', (all) => all.map((l) => [l.textContent.trim(), l.querySelector('input').disabled])), [['Slay the Green Dragon', true], ['Slay the Green Dragon', true], ["For the Lodge's members", true]]);
    check(n('Edit Your Page: every box has its label'), await page.$$eval('.rz-editpage input[type=text], .rz-editpage textarea', (all) => all.filter((i) => !i.labels.length || !i.labels[0].textContent.trim()).map((i) => i.name)), []);
    // Refused: at the first fault, with everything kept.
    await page.fill('input[name=motto]', 'x'.repeat(60) );
    await page.$eval('input[name=motto]', (i) => { i.removeAttribute('maxlength'); i.value = 'x'.repeat(61); });
    await page.fill('input[name=link2]', 'http://plain.example');
    await page.fill('textarea[name=words]', 'Typed.');
    await pick(page, 'inn');
    await go(page, '.rz-editpage .rz-daybar button');
    await shot(page, `edit-faults-${width}`);
    check(n('a refused save: each fault under its box, and everything kept'), [await words(page, '.rz-bet-why'), await page.inputValue('input[name=motto]'), await page.inputValue('input[name=link2]'), await page.inputValue('textarea[name=words]'), await page.$eval('input[name=banner]:checked', (i) => i.value)],
      [['Your motto is too long: 60 characters at most. Nothing was changed.', 'Link 2 must start with https://. Nothing was changed.'], 'x'.repeat(61), 'http://plain.example', 'Typed.', 'inn']);
    check(n('it opens at the first of them'), await page.evaluate(() => { const r = document.getElementById('rz-page-why').getBoundingClientRect(); return [location.hash, r.top >= 0 && r.bottom <= innerHeight]; }), ['#rz-page-why', true]);
    holds(n('the refused page: nothing is wider than the page'), await fits(page));
    await page.fill('input[name=motto]', 'Ask me about the Haberdashery.');
    await page.fill('input[name=link2]', '');
    await page.fill('textarea[name=words]', "I keep the forest road clear. New here? Find me in the village and I'll show you the way to the healer.");
    await pick(page, 'gardens');
    await go(page, '.rz-editpage .rz-daybar button');
    check(n('saved, it is one\'s own page, which says so'), [here(page).split('#')[0], await words(page, '.rz-boardline[role=status]')], [ROWAN, ['Your page is saved.']]);
    // And back to the game, as it was left.
    await go(page, '.rz-wayout');
    check(n('The Game is the page that was left'), await page.$eval('h1', (h) => h.textContent), village);
    await page.context().close();
  }

  if (parts.includes('keys')) {
    // Maren owns sixty portraits and her race's.
    const maren = await open('FeedMaren', 1366);
    await maren.goto(base + EDIT);
    const first = await maren.evaluate(() => [...document.images].filter((i) => i.closest('.rz-morepicks')).map((i) => i.complete && i.naturalWidth > 0).filter(Boolean).length);
    check('keys: twelve portraits, and the rest behind a line, not loaded', [await maren.$$eval('.rz-facepicks > label', (all) => all.length - document.querySelectorAll('.rz-morepicks label').length), await words(maren, '.rz-morepicks > summary'), first], [12, ['Show All 61'], 0]);
    await maren.focus('input[name=portrait]:checked');
    const picked = () => maren.$eval('input[name=portrait]:checked', (i) => i.closest('label').textContent.trim());
    const worn = await picked();
    await maren.keyboard.press('ArrowRight');
    const second = await picked();
    await maren.keyboard.press('ArrowLeft');
    check('keys: the arrows pick the next portrait and the one before', [worn !== second, await picked() === worn], [true, true]);
    await maren.keyboard.press('ArrowRight');
    await maren.focus('.rz-morepicks > summary');
    await maren.keyboard.press('Enter');
    await maren.waitForFunction(() => document.querySelector('.rz-morepicks').open);
    check('keys: "Show All" opens with Enter, and the picked one stays', [await picked() === second, await maren.$$eval('.rz-morepicks label', (all) => all.filter((l) => l.getBoundingClientRect().height > 0).length)], [true, 49]);
    await shot(maren, 'edit-all-1366');
    holds('keys: nothing is wider than the page with all of them', await fits(maren));
    await maren.focus('input[name=banner]:checked');
    const banner = () => maren.$eval('input[name=banner]:checked', (i) => i.value);
    const gone = [await banner()];
    for (let i = 0; i < 24; i++) { await maren.keyboard.press('ArrowRight'); gone.push(await banner()); }
    check('keys: the arrows go through the banners and pass over the one that is not earned', [new Set(gone).size, gone.includes('lodge'), gone.includes('dragon')], [23, false, true]);
    const ring = await maren.evaluate(() => { const input = document.querySelector('input[name=banner]:checked'), label = input.closest('label'); const s = getComputedStyle(label), t = getComputedStyle(input), i = getComputedStyle(label.querySelector('img')); return [s, t, i].some((c) => c.outlineStyle !== 'none' && parseFloat(c.outlineWidth) > 0) || s.boxShadow !== 'none'; });
    holds('keys: the one with the focus is marked', ring);
    await maren.focus('input[name=banner][value=village]');
    await maren.keyboard.press('Space');
    await Promise.all([maren.waitForNavigation(), maren.press('input[name=motto]', 'Enter')]);
    check('keys: Enter in a box saves', [here(maren).split('#')[0], await words(maren, '.rz-boardline[role=status]')], ['bio.php?char=5', ['Your page is saved.']]);
    // A post's dots, and a pin.
    await maren.focus('ul.rz-posts > li:nth-child(2) details.rz-post-more > summary');
    await maren.keyboard.press('Enter');
    await maren.keyboard.press('Tab');
    check('keys: a post of one\'s own has "Pin to Your Page" in its dots', await focused(maren), 'Pin to Your Page');
    const words2 = (await words(maren, 'ul.rz-posts > li:nth-child(2) > .rz-comment-body > .rz-comment-text'))[0];
    await Promise.all([maren.waitForNavigation(), maren.keyboard.press('Enter')]);
    check('keys: pinned, it stands first and the page opens at it', [here(maren).split('#')[0], await words(maren, '.rz-boardline[role=status]'), (await words(maren, 'ul.rz-posts > li:not(.rz-feed-said) > .rz-comment-body > .rz-comment-text'))[0]], ['bio.php?char=5', ['Pinned to your page.'], words2]);
    // Somebody reads while she writes: a new post does not come in by itself, a new heart does.
    const rowan = await open('FeedRowan', 1366);
    await rowan.clock.install();
    await rowan.goto(base + 'bio.php?char=5');
    const shown = await words(rowan, 'ul.rz-posts > li > .rz-comment-body > .rz-comment-text');
    await maren.goto(base + 'feed.php');
    await maren.fill('#inputinsertcommentary', 'Said while he reads.');
    await go(maren, '.rz-talkform input[type=submit], .rz-talkform button[type=submit]');
    await maren.goto(base + 'bio.php?char=5');
    const answer = 'ul.rz-posts > li:nth-child(1)';
    await maren.click(`${answer} details.rz-post-reply > summary`);
    await maren.fill(`${answer} input[name=reply]`, 'And under it.');
    await go(maren, `${answer} details.rz-post-reply button`);
    await rowan.clock.runFor(31000);
    await rowan.waitForFunction(() => document.querySelector('ul.rz-posts > li').textContent.includes('And under it.'), null, { polling: 100, timeout: 8000 }).catch(() => {});
    check('keys: an answer comes in, and a new post does not', [(await words(rowan, 'ul.rz-posts > li:first-child'))[0].includes('And under it.'), await words(rowan, 'ul.rz-posts > li > .rz-comment-body > .rz-comment-text')], [true, shown]);
    await rowan.context().close();
    await maren.context().close();
  }

  if (parts.includes('bare')) {
    const bare = await open('FeedRowan', 390, { javaScriptEnabled: false });
    await bare.goto(base + HESPERA);
    await bare.click('.rz-profile-acts details > summary');
    check('no scripts: the dots open', await bare.isVisible('.rz-post-menu button:text-is("Report This Page")'), true);
    await go(bare, '.rz-profile-acts > button');
    check('no scripts: Follow comes back to the page, which says so', [here(bare).split('#')[0], await words(bare, '.rz-boardline[role=status] > span'), await words(bare, '.rz-profile-acts > button')], [HESPERA, ['You now follow Hespera.'], ['Unfollow']]);
    await bare.goto(base + EDIT);
    await pick(bare, 'stables');
    await go(bare, '.rz-editpage .rz-daybar button');
    check('no scripts: a banner is picked and saved', [here(bare).split('#')[0], await bare.$eval('.rz-cover img', (i) => /stables\.svg/.test(i.src))], [ROWAN, true]);
    const maren = await open('FeedMaren', 390, { javaScriptEnabled: false });
    await maren.goto(base + EDIT);
    await maren.click('.rz-morepicks > summary');
    check('no scripts: "Show All" opens', await maren.$$eval('.rz-morepicks label', (all) => all.filter((l) => l.getBoundingClientRect().height > 0).length), 49);
    await shot(maren, 'edit-all-390');
    holds('no scripts: nothing is wider than the page with all of them', await fits(maren));
    await maren.context().close();
    await bare.context().close();
  }

  check('no message in the console on any of them', messages, []);
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(steps));
})().catch((error) => { console.error(error); process.exit(1); });
