// Maintenance task 97: the feed in Chromium, played as a player plays it, by its links. Run by feed.py, which installs the game, prepares the accounts and what they said, and
// serves it (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node feed.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const [base, out] = process.argv.slice(2);
const SHOTS = process.env.RZ_SHOTS || '';
const WIDTHS = [320, 390, 768, 1366];
const TABS = { Everyone: 'feed.php', Following: 'feed.php?op=following', Replies: 'feed.php?op=replies', Yours: 'feed.php?op=yours' };
const STOPPED = 'New messages have stopped coming in. Refresh';
// The parts to run: the widths, "comes", "stops" and "rest"; all of them unless RZ_PARTS names some. Each can have a game of its own, so they can run at the same time.
const parts = process.env.RZ_PARTS ? process.env.RZ_PARTS.split(',') : [...WIDTHS.map(String), 'comes', 'stops', 'rest'];
const steps = [];
const check = (step, found, wanted) => { steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found }); if (process.env.RZ_LOUD) { const { ok } = steps[steps.length - 1]; console.error(ok ? 'ok  ' : 'FAIL', Math.round(process.uptime()), step, ok ? '' : JSON.stringify(found)); } };
const holds = (step, found) => check(step, found, true);

(async () => {
  const browser = await chromium.launch();
  const open = async (login, width, options = {}) => {
    const context = await browser.newContext({ viewport: { width, height: width < 600 ? 844 : 900 }, deviceScaleFactor: 2, ...options });
    const page = await context.newPage();
    page.messages = [];
    page.asked = [];
    page.on('console', (m) => page.messages.push(m.text()));
    page.on('pageerror', (e) => page.messages.push(String(e)));
    page.on('request', (r) => page.asked.push([r.method(), r.url().replace(base, ''), r.headers().referer || '']));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', login);
    await page.fill('input[name=password]', 'Synthetic crawl player password');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    // A new character's first page has no links to go on with yet: the game's own way out of it is the village, or the Shades.
    if ((await page.textContent('h1')).includes('Corrupted')) await go(page, '.rz-main a');
    return page;
  };
  const go = async (page, selector) => Promise.all([page.waitForNavigation(), page.click(selector)]);
  const shot = async (page, name) => { if (SHOTS) await page.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage: true }); };
  const fits = (page) => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  // Each control of the page's own part that is smaller than a finger.
  const small = (page) => page.$$eval('.rz-main a, .rz-main button, .rz-main summary, .rz-main input:not([type=hidden]), .rz-tabbar a', (all) => all.filter((e) => {
    const r = e.getBoundingClientRect();
    return r.width && !e.closest('[aria-hidden=true]') && !e.matches('.rz-comment-name, .rz-skip') && (r.width < 44 || r.height < 44);
  }).map((e) => `${e.textContent.trim().slice(0, 30) || e.className} ${Math.round(e.getBoundingClientRect().width)}x${Math.round(e.getBoundingClientRect().height)}`));
  const words = (page, selector) => page.$$eval(selector, (all) => all.map((e) => e.textContent.replace(/\s+/g, ' ').trim()));
  const posts = (page) => words(page, 'ul.rz-posts > li.rz-post > .rz-comment-body > .rz-comment-text');
  const first = 'ul.rz-posts > li.rz-post:nth-child(1)';
  const at = (text) => `ul.rz-posts > li.rz-post:has(> .rz-comment-body > .rz-comment-text:text-is("${text}"))`;
  const button = '.rz-header-actions .rz-control-feed', tab = '.rz-tabbar a[href="feed.php"]';

  // Two answers to the reader's post, for the number, which opening Replies takes away.
  const answers = async () => {
    for (const login of ['FeedBrannock', 'FeedCorwin']) {
      const page = await open(login, 1366);
      await go(page, button);
      const post = at('sharpens a broadsword on the well.');
      await page.click(`${post} details.rz-post-reply > summary`);
      await page.fill(`${post} input[name=reply]`, 'Is it sharp?');
      await go(page, `${post} details.rz-post-reply button`);
      await page.context().close();
    }
  };
  const widths = WIDTHS.filter((width) => parts.includes(String(width)));
  for (const width of widths) {
    if (width !== widths[0]) await answers();
    const phone = width < 601, page = await open('FeedRowan', width), n = (words) => `${width}: ${words}`;
    // The button and the tab, on the village.
    await shot(page, `village-${width}`);
    if (phone) {
      check(n('the tabs of the village'), await words(page, '.rz-tabbar .rz-tab-label'), ['Go', 'FeedFeed: 2 new replies', 'Character', 'More']);
      check(n('its number, and the header has Mail alone'), [await words(page, `${tab} .rz-tabmark`), await page.isVisible(button), await page.isVisible('.rz-phonehead .rz-control-mail')], [['2'], false, true]);
    } else {
      check(n("the button is the header's first, with its number and its words"), [await page.$$eval('.rz-header-actions > a', (all) => all.map((a) => a.getAttribute('href'))), await page.getAttribute(button, 'aria-label'), await words(page, `${button} .rz-badge`), await page.isVisible('.rz-tabbar')],
        [['feed.php', 'mail.php', 'motd.php', 'petition.php'], 'Feed: 2 new replies', ['2'], false]);
    }
    const village = await page.$eval('h1', (h) => h.textContent);
    await go(page, phone ? tab : button);
    // The four tabs.
    for (const [name, address] of Object.entries(TABS)) {
      if (name !== 'Everyone') await go(page, `.rz-feedtabs a:has-text("${name}")`);
      await shot(page, `feed-${name.toLowerCase()}-${width}`);
      check(n(`${name}: its address, its title and the way back`), [page.url().replace(base, ''), await page.$eval('h1', (h) => h.textContent), await words(page, '.rz-wayout'), await words(page, '.rz-feedtabs a[aria-current] > span:first-child')], [address, "The Crier's Board", ['The Game'], [name]]);
      check(n(`${name}: the box, the tabs, the posts, the foot, one under the other`), await page.evaluate(() => { const at = ['.rz-feedbox', '.rz-feedtabs', 'ul.rz-posts', '.rz-talkfoot'].map((s) => document.querySelector(s).getBoundingClientRect().top); return at.every((top, n) => n === 0 || top > at[n - 1]); }), true);
      check(n(`${name}: one tab, or the button, is the marked one`), await page.$$eval(phone ? '.rz-tabbar a' : '.rz-header-actions > a', (all) => all.filter((a) => a.getAttribute('aria-current') === 'page').map((a) => a.getAttribute('href'))), ['feed.php']);
      check(n(`${name}: nothing is wider than the page`), await fits(page), true);
      if (phone) check(n(`${name}: every control is a target of 44px`), await small(page), []);
    }
    check(n('the board\'s picture'), await page.$eval('.rz-scene-img', (i) => /assets\/scenes\/board\./.test(i.src) && i.naturalWidth > 0), true);
    // Players You Blocked, and back.
    await go(page, 'a:text-is("Players You Blocked")');
    await shot(page, `blocked-${width}`);
    check(n('Players You Blocked'), [page.url().replace(base, ''), await words(page, '.rz-empty'), await words(page, '.rz-wayout'), await fits(page)], ['feed.php?op=blocked', ['You have not blocked anyone.'], ["The Crier's Board"], true]);
    await go(page, '.rz-wayout');
    if (phone) {
      await page.evaluate(() => document.getElementById('rz-more').scrollIntoView());
      await page.waitForTimeout(120);
      check(n('the feed stays the marked tab further down the page'), await page.$$eval('.rz-tabbar a', (all) => all.filter((a) => getComputedStyle(a).color === getComputedStyle(document.querySelector('.rz-tabbar a[aria-current]')).color).map((a) => a.getAttribute('href'))), ['feed.php']);
    }

    // The dots with the keyboard.
    const maren = at('Cedrik, an ale for the dwarf before he breaks something.'), dots = `${maren} > .rz-comment-body > .rz-post-top > details.rz-post-more`;
    await page.focus(`${dots} > summary`);
    await page.keyboard.press('Enter');
    await page.keyboard.press('Tab');
    const through = [await page.evaluate(() => document.activeElement.textContent)];
    await page.keyboard.press('Tab');
    through.push(await page.evaluate(() => document.activeElement.textContent));
    check(n('the dots open with Enter and are gone through with Tab'), [await page.$eval(dots, (d) => d.open), through], [true, ['Follow Maren', 'Block Maren']]);
    await shot(page, `feed-menu-${width}`);
    holds(n('nothing is wider than the page with a menu open'), await fits(page));
    await page.keyboard.press('Escape');
    check(n('Escape closes them, and the focus is on the dots'), [await page.$eval(dots, (d) => d.open), await page.evaluate(() => document.activeElement.matches('details.rz-post-more > summary'))], [false, true]);

    // "See All" and a heart in place.
    const hunt = at('Looking for two for the hunt at dusk. Level 8 and up. Bring your own potions.');
    await page.click(`${hunt} .rz-post-all`);
    await page.waitForFunction(() => document.querySelectorAll('ul.rz-post-replies[data-rz-all] > li').length === 3);
    const heart = `${hunt} > .rz-comment-body > .rz-post-acts > button.rz-post-act`;
    await page.click(heart);
    await page.waitForSelector(`${hunt} > .rz-comment-body > .rz-post-acts > button.rz-liked`);
    check(n('a heart and "See All" change in place'), [page.url(), await page.$eval(heart, (b) => b.value.split(':')[0])], [base + 'feed.php', 'unlike']);
    await page.click(heart);
    await page.waitForSelector(`${hunt} > .rz-comment-body > .rz-post-acts > button.rz-post-act:not(.rz-liked)`);
    await page.click(`${hunt} details.rz-post-reply > summary`);
    // The box has the focus once it is open; a letter typed before that is one of the page's keys.
    await page.waitForFunction(() => document.activeElement.matches('.rz-post-reply input[name=reply]'));
    await page.keyboard.type("Don't start without me.");
    await shot(page, `feed-reply-${width}`);
    if (phone) check(n('the box for a reply is a target of 44px'), await small(page), []);
    holds(n('nothing is wider than the page with it'), await fits(page));

    // A player's page, and back to the tab it was opened from.
    await go(page, '.rz-feedtabs a:has-text("Following")');
    page.asked.length = 0;
    await go(page, `${first} a.rz-comment-name`);
    await shot(page, `player-${width}`);
    check(n("a player's page from the feed: no menu, the way back, no referrer"), [/^bio\.php\?char=\d+&from=feed$/.test(page.url().replace(base, '')), await page.$('#rz-nav') === null, await words(page, '.rz-wayout'), page.asked[0][2], await fits(page)], [true, true, ["The Crier's Board"], '', true]);
    await go(page, '.rz-wayout');
    check(n('the way back is the tab it was opened from'), page.url().replace(base, ''), 'feed.php?op=following');
    await go(page, '.rz-wayout');
    check(n('and The Game is the page the player left'), await page.$eval('h1', (h) => h.textContent), village);
    check(n('no message in the console'), page.messages, []);
    await page.context().close();
  }

  // What comes in by itself, with a clock of the test's.
  const tick = async (page) => {
    await page.evaluate(() => { if (!window.answers) { const ask = window.fetch; window.answers = []; window.fetch = (...all) => ask(...all).then((r) => { r.clone().text().then((text) => window.answers.push(text)); return r; }); } });
    // The page's clock is the test's, the server's its own: an answer that comes too soon is asked for again once its ten seconds are over, by the page itself or by this.
    const from = await page.evaluate(() => window.answers.length);
    const said = () => page.evaluate((from) => window.answers.slice(from).find((answer) => !answer.includes('Too soon.')), from);
    for (let wait = 15100; ; wait = 11000) {
      const had = await page.evaluate(() => window.answers.length);
      await page.clock.runFor(wait);
      await page.waitForFunction((had) => window.answers.length > had, had);
      if (await said()) return said();
      await new Promise((done) => setTimeout(done, 10100));
      if (await said()) return said();
    }
  };
  const rowan = await open('FeedRowan', 390), maren = await open('FeedMaren', 1366);
  await rowan.clock.install();
  if (parts.includes('comes')) {
  await go(maren, button);
  const speaks = async (text) => { await maren.goto(base + 'feed.php'); await maren.fill('#inputinsertcommentary', text); await go(maren, '.rz-feedbox input[type=submit]'); };
  for (const [name, address] of [['Everyone', 'feed.php'], ['Following', 'feed.php?op=following']]) {
    await rowan.goto(base + address);
    await rowan.evaluate(() => { window.here = true; });
    await rowan.click(`${first} details.rz-post-reply > summary`);
    await rowan.clock.runFor(20);
    await rowan.keyboard.type('Half of it');
    const held = (await posts(rowan))[0], from = rowan.asked.length;
    await speaks(`Said to ${name}.`);
    await maren.click(`${at(held)} > .rz-comment-body > .rz-post-acts > button.rz-post-act`);
    await tick(rowan);
    await rowan.waitForFunction((text) => document.querySelector('ul.rz-posts > li.rz-post > .rz-comment-body > .rz-comment-text').textContent === text, `Said to ${name}.`);
    check(`${name}: a post of the other's comes in by itself, with its place and its time, and the reply that is being written stays`,
      [(await posts(rowan)).slice(0, 2), await words(rowan, `${first} .rz-post-from`), await rowan.evaluate(() => [window.here, document.activeElement.value])], [[`Said to ${name}.`, held], ['Degolburg Square · just now'], [true, 'Half of it']]);
    await rowan.keyboard.type(', and the rest');
    check(`${name}: written on`, await rowan.evaluate(() => document.activeElement.value), 'Half of it, and the rest');
    check(`${name}: its questions are POSTs to an address that names nothing`, [...new Set(rowan.asked.slice(from).filter(([, url]) => url.includes('chatfeed')).map(([method, url]) => `${method} ${url}`))], ['POST chatfeed.php']);
    holds(`${name}: the name in it opens the player's page`, (await rowan.getAttribute(`${first} a.rz-comment-name`, 'href')) === 'bio.php?char=5&from=feed');
    await rowan.evaluate(() => document.querySelector('details.rz-post-reply[open]').open = false);
  }
  // With nothing new the answer is small, and the next one holds the heart alone.
  await rowan.goto(base + 'feed.php');
  let answer = await tick(rowan);
  check('with nothing new an answer names no post', [answer.length < 300, JSON.parse(answer).posts, JSON.parse(answer).rows], [true, [], []]);
  await maren.goto(base + 'feed.php');
  await maren.click(`${first} > .rz-comment-body > .rz-post-acts > button.rz-post-act`);
  await maren.waitForSelector(`${first} > .rz-comment-body > .rz-post-acts > button.rz-liked`);
  answer = JSON.parse(await tick(rowan));
  check('a heart is answered as the one post it is on', [answer.posts.length, await words(rowan, `${first} > .rz-comment-body > .rz-post-acts > button.rz-post-act`)], [1, ['Like, 1']]);
  await speaks('Going soon.');
  await tick(rowan);
  await rowan.waitForFunction(() => document.querySelector('ul.rz-posts .rz-comment-text').textContent === 'Going soon.');
  await maren.goto(base + 'feed.php');
  await maren.click(`${first} details.rz-post-more > summary`);
  await go(maren, `${first} .rz-post-menu button:text-is("Take Down")`);
  await go(maren, 'button:text-is("Take It Down")');
  check("taken down, the feed opens where it stood, with the press's words", [maren.url().replace(base, ''), await words(maren, '.rz-feed-said .rz-boardline')], ['feed.php#rz-feed-at', ['Your post is down.']]);
  await tick(rowan);
  await rowan.waitForFunction(() => document.querySelector('ul.rz-posts .rz-comment-text').textContent !== 'Going soon.');
  holds('and it is gone from the open page', !(await posts(rowan)).includes('Going soon.'));
  }

  // It stops for good: each time the page says so, over the posts, with Refresh.
  const over = (page) => page.evaluate(() => { const line = document.querySelector('.rz-comment-waiting'); return line && [line.textContent.replace(/\s+/g, ' ').trim(), line.nextElementSibling === document.querySelector('ul.rz-posts'), line.querySelector('a').getAttribute('href')]; });
  if (parts.includes('stops')) for (const [how, does] of [['fifteen minutes without a key, a click or a touch', async (page) => { await page.clock.runFor(16 * 60 * 1000); }],
    ['a refusal', async (page) => { await page.route('**/chatfeed.php*', (route) => route.fulfill({ status: 403, contentType: 'application/json', body: '{"error":"Not available."}' })); await page.clock.runFor(15100); }],
    ['no network', async (page) => { await page.route('**/chatfeed.php*', (route) => route.abort()); await page.clock.runFor(15100); }]]) {
    for (const [name, address, refresh] of [['the feed', 'feed.php?op=following', /^feed\.php\?op=following$/], ['the village', null, /^village\.php\?refresh=1&c=/]]) {
      await rowan.unroute('**/chatfeed.php*');
      if (address) await rowan.goto(base + address); else { await rowan.goto(base + 'feed.php'); await go(rowan, '.rz-wayout'); }
      check(`${name}: nothing is said of it while it goes on`, await over(rowan), null);
      await does(rowan);
      await rowan.waitForSelector('.rz-comment-waiting');
      const said = await over(rowan);
      check(`${name}, ${how}: the page says so over the posts, with Refresh`, [said[0], said[1], refresh.test(said[2])], [STOPPED, true, true]);
      await rowan.unroute('**/chatfeed.php*');
      await go(rowan, '.rz-comment-waiting a');
      check(`${name}, ${how}: Refresh is the page again`, [await over(rowan), rowan.url().replace(base, '').split(/[?&]c=/)[0]], [null, address || 'village.php?refresh=1']);
    }
  }
  const quiet = rowan.messages.filter((m) => !/Failed to load resource/.test(m));
  check('no message of the page\'s own in the console', [quiet, maren.messages], [[], []]);

  // The dead, and the fight for the button.
  if (parts.includes('rest')) {
  const dead = await open('FeedDead', 390);
  await go(dead, tab);
  await shot(dead, 'dead-390');
  check('the dead have no box and no bubble, and a heart', [await words(dead, '.rz-feed-dead'), await dead.$('.rz-feedbox, .rz-post-reply, .rz-talkform') === null, (await dead.$$('button.rz-post-act')).length > 20, await fits(dead)], [["The dead can read and like here. You can post once you're alive again."], true, true, true]);
  for (const width of [390, 1366]) {
    const fighter = await open('FeedCorwin', width);
    // The second time they are in the fight still.
    if (width === 390) {
      await go(fighter, 'a[href^="forest.php"]');
      await go(fighter, 'a[href*="forest.php?op=search"], button:has-text("Look for Something")');
    }
    await shot(fighter, `fight-${width}`);
    const left = await fighter.$eval('h1', (h) => h.textContent), fights = (await fighter.$$('.rz-battle form button')).length;
    await go(fighter, width < 601 ? tab : button);
    check(`${width}: from a fight the box speaks from the forest`, await words(fighter, '.rz-feedbox > label'), ['Say something from The Forest']);
    await go(fighter, '.rz-wayout');
    check(`${width}: and the fight is there as it was`, [await fighter.$eval('h1', (h) => h.textContent), (await fighter.$$('.rz-battle form button')).length], [left, fights]);
    await fighter.context().close();
  }
  }
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(steps));
})().catch((error) => { console.error(error); process.exit(1); });
