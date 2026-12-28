// Maintenance task 13 (TESTS 8): the staff shell at phone width with scripts off. Run by staff_shell.py, which installs
// the game, starts it (tap_targets.py's harness) and checks the result; CI has no browser, so this is a local check
// (CLAUDE.md, "No test may skip in CI").
//
// 1. Every staff page an administrator reaches by links from Staff home, at 390 x 844 with scripts off: the page is no
//    wider than the screen (the document's scroll width), it is in the shell, the Menu is closed with its summary a
//    44px tap target, and the navigation inside it is not shown.
// 2. The Menu with scripts off, by the real path (no crawl header): the village's Staff home link; on Staff home a tap
//    on Menu opens it and shows its entries; a tap on Settings opens the Settings page, its Menu closed again; there a
//    tap on Menu and on Back to the game reaches the village.
// 3. At 1440 x 900 with scripts off, Staff home shows its navigation with the Menu closed, the summary hidden.
// node staff-shell.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_STAFF_PICTURES;
const ADMIN = ['CrawlAdmin', 'Synthetic crawl admin password'];
// MAINT8A's inventory of scripts only staff can open, and a module's admin pages.
const STAFF = /^(superuser|user|viewpetition|moderate|bios|donators|untranslated|titleedit|creatures|taunt|masters|mounts|companions|weaponeditor|armoreditor|badword|modules|configuration|referers|stats|gamelog|looteditor)\.php|^runmodule\.php\?(?=.*(?:admin=true|manage=true))/;
// Every link that changes something, and pages that are not a staff page's own view.
// (mounts.php?op=xml is the mount list's owner lookup, an XML answer for its script, not a page.)
const SKIP = /op=(del|delete|save|saveban|delban|special|savemodule|lasthit|activate|deactivate|install|uninstall|mass|reinstall|webcron_|accountmail_|confirm|keepalive|newsdelete|repair|close|mark|status|addbounty|cleanup|closebounty|grant|rebuild|setstat|block|unblock|xml)|logout|setnewday|fixnavs|\bsubop=|commentid|removecomment|massmod|translatortool/i;
const pageKey = (href) => {
  const [script, query = ''] = href.split('?');
  const params = new URLSearchParams(query); params.delete('c');
  const keep = ['op', 'act', 'manage', 'admin', 'module'];
  return script + '?' + [...params.keys()].sort().map(n => keep.includes(n) ? n + '=' + params.get(n) : n).join('&');
};
// What a page shows: its width, the shell's marks, the Menu's state and box, and whether its navigation shows.
const MEASURE = () => {
  // Shown: rendered, visible and with a size. checkVisibility() is false inside a closed details element, whose content
  // still has layout boxes.
  const box = (el) => { if (!el) return null; const r = el.getBoundingClientRect();
    return { w: Math.round(r.width * 10) / 10, h: Math.round(r.height * 10) / 10, shown: el.checkVisibility({ visibilityProperty: true }) && r.width > 0 && r.height > 0 }; };
  const menu = document.querySelector('details.rz-staffmenu');
  const entries = [...document.querySelectorAll('nav.rz-staffnav a.rz-navitem')];
  return { title: document.title, staff: document.body.classList.contains('rz-staff'), innerWidth: window.innerWidth,
    scrollWidth: document.documentElement.scrollWidth, open: menu ? menu.open : null, summary: box(document.querySelector('summary.rz-staffmenu-toggle')),
    entries: entries.length, entriesShown: entries.filter(a => box(a).shown).length,
    current: (document.querySelector('nav.rz-staffnav a[aria-current="page"] .rz-navlabel') || {}).textContent || null };
};
const signIn = async (page) => {
  await page.goto(base + 'home.php');
  await page.fill('input[name=name]', ADMIN[0]);
  await page.fill('input[name=password]', ADMIN[1]);
  // Enter in the password field submits the form as the button does (on a phone the game's tab bar can cover the button).
  await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
};
// Follows a link as a tap on it does: its own address, the game's counter in it (on the village, a player page, the
// phone's tab bar can cover the link).
const follow = async (page, el) => page.goto(new URL(await el.getAttribute('href'), page.url()).href);
const link = (page, prefix) => page.$(`a[href^="${prefix}"]`);
// The five pages of maintenance task 74 and their own (docs/UI-DESIGN-SPEC.md, "Staff screens: the parts"), and a page the harness
// makes of the parts none of them shows yet (crawl-parts.php, in the temporary copy alone).
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1280, 800], [1440, 900], [844, 390]];
const PARTS = { home: 'superuser.php', chat: 'superuser.php?op=chat', log: 'gamelog.php', dates: 'gamelog.php?from=2026-01-01&cat=crawl', numbers: 'stats.php', days: 'stats.php?op=graph', sites: 'referers.php',
  site: 'referers.php?site=example.com', sort: 'referers.php?op=rebuild', gone: 'referers.php?site=nowhere', rows: 'crawl-parts.php' };
// What is wrong with the page at this size: too wide, something cut, a target too small, text too faint, a box with no label.
const wrong = (page) => page.evaluate(() => {
  const found = [];
  if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
  const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
  const main = document.querySelector('.rz-main');
  for (const e of main.querySelectorAll('*')) {
    if (shown(e) && !e.closest('select, svg, input, textarea, .rz-sr') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
  }
  if (innerWidth <= 600) for (const e of main.querySelectorAll('a, button, summary, input:not([type=hidden]), select, textarea')) {
    const rects = [...e.getClientRects()], w = Math.max(...rects.map((r) => r.width)), h = Math.max(...rects.map((r) => r.height));
    if (shown(e) && (w < 43.9 || h < 43.9)) found.push(`small ${(e.textContent || e.name || e.value).trim().slice(0, 30)} ${Math.round(w)}x${Math.round(h)}`);
  }
  for (const e of main.querySelectorAll('input:not([type=hidden], [type=submit]), select, textarea')) if (!e.labels.length) found.push('no label ' + e.name);
  const parts = (color) => (color.match(/[\d.]+/g) || []).map(Number);
  const light = ([r, g, b]) => [r, g, b].map((v) => (v /= 255) <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4).reduce((sum, v, n) => sum + v * [0.2126, 0.7152, 0.0722][n], 0);
  const walk = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
  while (walk.nextNode()) {
    const e = walk.currentNode.parentElement;
    if (!walk.currentNode.data.trim() || !shown(e) || e.closest('.rz-sr, option')) continue;
    let ground = null;
    for (let up = e; up && !ground; up = up.parentElement) { const c = parts(getComputedStyle(up).backgroundColor); if (c.length === 3 || c[3] > 0) ground = c; }
    const [a, b] = [light(parts(getComputedStyle(e).color)), light(ground || [0, 0, 0])].sort((x, y) => y - x);
    if ((a + 0.05) / (b + 0.05) < 4.5) found.push(`faint ${walk.currentNode.data.trim().slice(0, 30)}`);
  }
  return [...new Set(found)];
});
const parts = async (browser) => {
  const steps = [], messages = [];
  const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });
  const open = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, ...options });
    const page = await context.newPage();
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of 404/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(page.url() + ' ' + m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    await signIn(page);
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': '1' });
    return page;
  };
  const page = await open();
  const look = async (page, kind, sizes) => {
    for (const [name, path] of Object.entries(PARTS)) {
      await page.goto(base + path);
      await page.evaluate(() => document.fonts.ready.then(() => true));
      const found = [];
      for (const [width, height] of sizes) {
        await page.setViewportSize({ width, height });
        for (const line of await wrong(page)) found.push(`${width}: ${line}`);
        if (pictures) await page.screenshot({ path: `${pictures}/${kind}-${name}-${width}.png`, fullPage: true });
      }
      check(`${kind}: ${name} at ${sizes.length} sizes`, found, []);
    }
  };
  await look(page, 'ordinary', SIZES);
  // The first screen of a phone: Staff Home's first three rows; the log's find and its first three entries.
  await page.setViewportSize({ width: 390, height: 844 });
  const lows = async (path, selector) => { await page.goto(base + path); return page.$$eval(selector, (es) => es.slice(0, 3).map((e) => Math.round(e.getBoundingClientRect().bottom))); };
  const rows = await lows('superuser.php', '.rz-srow'), lines = await lows('gamelog.php', '.rz-slog > li'), find = await lows('gamelog.php', '.rz-sfind');
  result_first.push(...[['Staff Home, three rows', rows], ['the log, its find', find], ['the log, three entries', lines]].map(([what, at]) => `${what}: ${at.join(', ')}`));
  check('the first screen at 390 x 844', [rows.length, lines.length, [...rows, ...find, ...lines].every((at) => at <= 844)], [3, 3, true]);
  // The worst: an address of 2,000 letters, an entry with no space in it, names of 25 wide letters, numbers of seven figures.
  const answer = await (await page.request.post(base + 'crawl-set.php')).text();
  check('the worst rows', answer, 'ok');
  await look(page, 'worst', SIZES);
  // With scripts off: the same, and each line opens with a press.
  const plain = await open({ javaScriptEnabled: false });
  await look(plain, 'no script', [[390, 844], [1280, 800]]);
  for (const width of [320, 390, 1280]) {
    await plain.setViewportSize({ width, height: 800 });
    await plain.goto(base + PARTS.rows);
    await plain.click('.rz-smore > summary');
    const box = await plain.$eval('.rz-smore > div', (e) => { const r = e.getBoundingClientRect(); return [e.checkVisibility(), r.left >= 0, r.right <= innerWidth]; });
    check(`More opens with no script at ${width}`, [box, await wrong(plain)], [[true, true, true], []]);
  }
  await plain.goto(base + PARTS.log);
  await plain.click('.rz-sfind-more > summary');
  await plain.fill('#rz-find-from', '2026-12-31');
  await plain.fill('#rz-find-to', '2026-01-01');
  await plain.selectOption('#rz-find-cat', 'crawl');
  await Promise.all([plain.waitForNavigation(), plain.click('.rz-sfind button')]);
  check('the log\'s find with no script', [plain.url().replace(base, ''), await plain.$eval('.rz-sfind-more', (e) => e.open), await plain.$eval('#rz-find-cat', (e) => e.value)],
    ['gamelog.php?q=&cat=crawl&from=2026-12-31&to=2026-01-01', true, 'crawl']);
  check('no message in the console', messages, []);
  return steps;
};
const result_first = [];

(async () => {
  const browser = await chromium.launch();
  const result = { pages: [], menu: [], desktop: null };
  const phone = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, isMobile: true, hasTouch: true, javaScriptEnabled: false };

  // 1. Every staff page.
  let context = await browser.newContext(phone);
  let page = await context.newPage();
  await signIn(page);
  await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': '1' });
  const seen = new Set(); const queue = ['superuser.php'];
  while (queue.length && seen.size < 400) {
    const path = queue.shift();
    const key = pageKey(path);
    if (seen.has(key)) continue; seen.add(key);
    let status = 0;
    try { const r = await page.goto(base + path, { waitUntil: 'load', timeout: 20000 }); status = r ? r.status() : 0; }
    catch (e) { result.pages.push({ path, error: String(e).slice(0, 200) }); continue; }
    await page.evaluate(() => document.fonts.ready.then(() => true));
    result.pages.push({ path, final: page.url().replace(base, ''), status, ...(await page.evaluate(MEASURE)) });
    for (let href of await page.$$eval('a[href]', as => as.map(a => a.getAttribute('href')))) {
      href = (href || '').replace(/&amp;/g, '&').replace(/#.*$/, '');
      if (!STAFF.test(href) || SKIP.test(href)) continue;
      if (!seen.has(pageKey(href))) queue.push(href);
    }
  }
  await context.close();

  // 2. The Menu, by the real path.
  context = await browser.newContext(phone);
  page = await context.newPage();
  // A tap on the Menu's summary, where the page has one (a page without the shell has none: its steps then fail).
  const tapMenu = async () => { const summary = await page.$('summary.rz-staffmenu-toggle'); if (summary) await summary.click(); };
  const step = async (name, ok, extra = {}) => result.menu.push({ step: name, ok: !!ok, url: page.url().replace(base, ''), ...(await page.evaluate(MEASURE)), ...extra });
  await signIn(page);
  for (let n = 0; n < 3 && !page.url().includes('village.php'); n++) { const v = await link(page, 'village.php'); if (v) await follow(page, v); }
  const home = await link(page, 'superuser.php');
  await step('the village offers Staff home', home);
  if (home) {
    await follow(page, home);
    let m = await page.evaluate(MEASURE);
    await step('Staff home: the Menu closed, its entries hidden', m.staff && m.open === false && m.summary && m.summary.shown && m.summary.h >= 44 && m.entriesShown === 0 && m.entries > 0);
    await tapMenu();
    m = await page.evaluate(MEASURE);
    await step('a tap on Menu opens it: every entry shown', m.open === true && m.entries > 0 && m.entriesShown === m.entries && m.scrollWidth <= 390);
    const settings = await page.$('nav.rz-staffnav a[href^="configuration.php"]:not([href*="op="])');
    await step('the open Menu offers Settings', settings);
    if (settings) {
      await Promise.all([page.waitForNavigation(), settings.click()]);
      m = await page.evaluate(MEASURE);
      await step('a tap on Settings opens the Settings page, its Menu closed', m.title === 'Settings' && m.current === 'Settings' && m.open === false && m.entriesShown === 0 && m.scrollWidth <= 390);
      await tapMenu();
      const back = await page.$('nav.rz-staffnav .rz-staffnav-back a[href^="village.php"]');
      await step('there the open Menu offers Back to the game', back && (await back.isVisible()));
      if (back) {
        await Promise.all([page.waitForNavigation(), back.click()]);
        m = await page.evaluate(MEASURE);
        await step('a tap on Back to the game reaches the village, the player frame', page.url().includes('village.php') && !m.staff && m.open === null);
      }
    }
  }
  await context.close();

  // 3. A desktop.
  context = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1, javaScriptEnabled: false });
  page = await context.newPage();
  await signIn(page);
  await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': '1' });
  await page.goto(base + 'superuser.php');
  const d = await page.evaluate(MEASURE);
  result.desktop = { ...d, ok: d.staff && d.open === false && d.summary && !d.summary.shown && d.entries > 0 && d.entriesShown === d.entries && d.scrollWidth <= 1440 };
  await context.close();

  // 4. The parts of maintenance task 74, on their five pages, with ordinary rows and with the worst.
  result.parts = await parts(browser);
  result.first = result_first;
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(result));
})();
