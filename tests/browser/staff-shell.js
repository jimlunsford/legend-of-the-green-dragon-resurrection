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
// makes of the parts none of them shows yet (crawl-parts.php, in the temporary copy alone). Then those of maintenance task 75, and of
// 76, and of 77; an address that ends in a ! is looked at with every line of its form, or every row's, open.
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1280, 800], [1440, 900], [844, 390]];
const PARTS = { home: 'superuser.php', chat: 'superuser.php?op=chat', log: 'gamelog.php', dates: 'gamelog.php?from=2026-01-01&cat=crawl', numbers: 'stats.php', days: 'stats.php?op=graph', sites: 'referers.php',
  site: 'referers.php?site=example.com', sort: 'referers.php?op=rebuild', gone: 'referers.php?site=nowhere', rows: 'crawl-parts.php',
  accounts: 'user.php', sought: 'user.php?sort=emailaddress&q=Crawl', account: 'user.php?op=edit&userid=2', lines: 'user.php?op=edit&userid=2!', module: 'user.php?op=edit&subop=module&userid=2&module=outhouse',
  record: 'user.php?op=debuglog&userid=2', repair: 'user.php?op=repair&userid=3', nobody: 'user.php?op=edit&userid=999', nothing: 'user.php?q=nobody-has-this' };
const BOARD = 'runmodule.php?module=criersboard&op=staff', MOTTOS = 'runmodule.php?module=gallery&op=profiles&admin=true';
const MODERATES = { moderation: 'moderate.php', older: 'moderate.php?area=&comscroll=1', place: 'moderate.php?area=inn', hall: 'moderate.php?area=clan-1', silent: 'moderate.php?area=veterans', refused: 'moderate.php?area=nowhere',
  deletions: 'moderate.php?op=audit', mine: 'moderate.php?op=audit&moderator=1', bios: 'bios.php', mottos: MOTTOS, board: BOARD, opened: BOARD + '!', boards: BOARD + 'audit' };
const BANS = 'user.php?op=removeban', ADD = 'user.php?op=setupban', PETITION = 'viewpetition.php?op=view&id=';
const CASES = { petitions: 'viewpetition.php!', petition: PETITION + '1', details: PETITION + '1&viewpageinfo=1', visitor: PETITION + '2', unreachable: PETITION + '3', reported: PETITION + '4!', closed: PETITION + '5', unknown: PETITION + '999',
  bans: BANS, stopped: BANS + '!', soon: BANS + '&duration=1+week', ban: ADD, 'ban-player': ADD + '&userid=2!', 'ban-staff': ADD + '&userid=1!', points: 'donators.php', 'points-for': 'donators.php?op=add1&name=CrawlPlayer&ret=%2Fuser.php%3Fop%3Dedit%26userid%3D2' };
// And of maintenance task 78: Settings, a find with one, many and none, and each of the ten groups with every line open.
const GROUP = 'configuration.php?group=', FOUND = 'configuration.php?find=';
const SETTINGS = { settings: 'configuration.php', 'settings-open': 'configuration.php!', 'find-one': FOUND + 'innfee', 'find-many': FOUND + 'a', 'find-none': FOUND + 'W'.repeat(200), 'group-place': GROUP + 'play&set=innfee', 'group-none': GROUP + 'nowhere',
  ...Object.fromEntries(['server', 'security', 'accounts', 'chat', 'names', 'day', 'play', 'economy', 'housekeeping', 'languages'].map((name) => ['group-' + name, GROUP + name + '!'])) };
// And of maintenance task 78b: Modules in each choice of "Show", the settings of six modules, Web Maintenance and Account Mail.
const OF = 'configuration.php?op=modulesettings&module=', WEB = 'configuration.php?op=webcron', LETTERS = 'configuration.php?op=accountmail', FOREST = 'modules.php?cat=Forest%20Specials';
const RUNS = { modules: 'modules.php!', 'modules-name': 'modules.php?sortby=formalname&order=1', 'modules-off': 'modules.php?sortby=active&order=1', 'modules-new': 'modules.php?sortby=installdate&order=0', 'modules-old-order': 'modules.php?sortby=moduleauthor&order=0',
  'modules-kind': FOREST + '!', 'modules-none': 'modules.php?show=uninstalled!', 'module-bad': 'modules.php?op=other', ...Object.fromEntries(['cedrikspotions', 'crazyaudrey', 'outhouse', 'gallery', 'cities', 'sethsong'].map((name) => ['module-' + name, OF + name + '&cat=Inn'])),
  'module-unknown': OF + 'nowhere', web: WEB, 'web-form': WEB + '_on', mail: LETTERS + '!' };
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
    // A box or a choice in its label: the whole label is the target.
    const rects = [...(e.matches('[type=checkbox], [type=radio]') && e.closest('label') || e).getClientRects()], w = Math.max(...rects.map((r) => r.width)), h = Math.max(...rects.map((r) => r.height));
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
    // What "Copy It" puts on the clipboard is read back from it.
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, permissions: ['clipboard-read', 'clipboard-write'], ...options });
    const page = await context.newPage();
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of 40[03459]/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(page.url() + ' ' + m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    await signIn(page);
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': '1' });
    return page;
  };
  const page = await open();
  const openLines = (page) => page.$$eval('.rz-sfolds > details, .rz-sopens, .rz-sline, .rz-srow:first-child .rz-smore:has(.rz-smore-line, form[action*="setstat"])', (all) => all.forEach((e) => { e.open = true; }));
  const measured = async (page, kind, name, sizes) => {
    await page.evaluate(() => document.fonts.ready.then(() => true));
    const found = (await page.$('.rz-staffnav')) ? [] : [`not a page of the staff's: ${page.url().replace(base, '')}`];
    for (const [width, height] of sizes) {
      await page.setViewportSize({ width, height });
      for (const line of await wrong(page)) found.push(`${width}: ${line}`);
      if (pictures) await page.screenshot({ path: `${pictures}/${kind}-${name}-${width}.png`, fullPage: true });
    }
    check(`${kind}: ${name} at ${sizes.length} sizes`, found, []);
  };
  const look = async (page, kind, sizes, all = { ...PARTS, ...MODERATES, ...CASES, ...SETTINGS, ...RUNS }) => {
    for (const [name, path] of Object.entries(all)) {
      await page.goto(base + path.replace(/!$/, ''));
      if (path.endsWith('!')) await openLines(page);
      await measured(page, kind, name, sizes);
    }
  };
  // One account's answers: a refused save, the same form put right, the three questions, a deletion's, and a repair's.
  const pressed = async (page, selector) => (await Promise.all([page.waitForNavigation(), page.click(selector)]))[0].status();
  const answers = async (page, kind, sizes, scripts) => {
    // Values of its own each time, so that there is something to save.
    const gems = String(7 + ['ordinary', 'worst', 'no script'].indexOf(kind)), stick = `A <b>stick</b> ${gems}`;
    const line = (name) => `.rz-sfolds > details:has(#showformaccount-${name}) > summary`;
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + PARTS.account);
    await page.click(line('gems'));
    await page.fill('#showformaccount-gems', 'many');
    await page.fill('#showformaccount-weapon', stick);
    await page.fill('#showformaccount-newpassword', 'Synthetic typed password');
    check(`${kind}: a refused save`, [await pressed(page, '.rz-ssave button'), await page.$eval('#showformaccount-gems', (e) => [e.value, e.closest('details').open, e.getAttribute('aria-invalid')]),
      await page.inputValue('#showformaccount-weapon'), await page.inputValue('#showformaccount-newpassword'), (await page.content()).includes('Synthetic typed')], [400, ['many', true, 'true'], stick, '', false]);
    await page.click('.rz-srefused a[href="#showformaccount-gems"]');
    // The browser scrolls to it in its own time.
    let there = false;
    for (let n = 0; n < 20 && !there; n++) {
      there = await page.$eval('#showformaccount-gems', (e) => { const r = e.getBoundingClientRect(), bar = document.querySelector('.rz-ssave').getBoundingClientRect(); return r.top >= 0 && r.bottom <= bar.top; });
      if (!there) await new Promise((done) => setTimeout(done, 50));
    }
    check(`${kind}: the line at the top leads to the box`, there, true);
    await measured(page, kind, 'refused', sizes);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.fill('#showformaccount-gems', gems);
    check(`${kind}: the same form put right`, [await pressed(page, '.rz-ssave button'), await page.$eval('.rz-donenote', (e) => e.textContent.trim())], [200, `Saved. Gems: ${gems}. Weapon: ${stick}.`]);
    await measured(page, kind, 'saved', sizes);
    for (const name of ['newday', 'fixnavs', 'clearvalidation']) {
      await page.goto(base + PARTS.account);
      await pressed(page, `button[name=${name}]`);
      check(`${kind}: ${name} asks`, await page.$$eval('.rz-ask h2, .rz-ask button, .rz-ask a', (all) => all.length), 3);
      await measured(page, kind, name, sizes);
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + PARTS.accounts);
    await page.click('.rz-srow:last-child .rz-smore > summary');
    await measured(page, kind, 'more', sizes.filter(([width]) => width <= 601 || width >= 1280));
    await pressed(page, '.rz-srow:last-child .rz-button-danger');
    await measured(page, kind, 'delete', sizes);
    if (!scripts) return;
    // The save stays on the screen, and what gets the focus, going down with Tab and up again, is never under it.
    for (const [width, height] of [[390, 844], [844, 390], [1280, 800]]) {
      await page.setViewportSize({ width, height });
      await page.goto(base + PARTS.account);
      await openLines(page);
      await page.focus('.rz-sfolds summary');
      const under = [];
      let steps = 0;
      for (const key of ['Tab', 'Shift+Tab']) for (let n = 0; n < 150; n++) {
        await page.keyboard.press(key);
        const at = await page.evaluate(() => { const e = document.activeElement, bar = document.querySelector('.rz-ssave'), r = e.getBoundingClientRect(), b = bar.getBoundingClientRect();
          return { inside: !!e.closest('.rz-sform'), bar: bar.contains(e), over: r.top < b.bottom && r.bottom > b.top + 1, seen: b.bottom <= innerHeight + 1 && b.top < innerHeight, name: e.name || e.textContent.trim().slice(0, 20) }; });
        if (!at.inside || at.bar) break;
        steps++;
        if (at.over || !at.seen) under.push(`${key} ${at.name}`);
      }
      check(`the save at ${width} x ${height}: over 150 steps`, [steps > 150, under], [true, []]);
    }
  };
  // The moderator's presses: what a tap ticks, what the button says, a ban without a reason, a deletion, what is put back, a bio, a motto and
  // the board, each page looked at after it.
  const moderates = async (page, kind, sizes, scripts) => {
    const row = (name) => `.rz-mrow:has(.rz-comment-name:text("${name}"))`, bar = '.rz-ssave button';
    const said = () => page.$$eval('.rz-donenote', (all) => all.map((e) => e.textContent.trim()));
    const phone = async (path) => { await page.setViewportSize({ width: 390, height: 844 }); if (path) await page.goto(base + path); };
    await phone('moderate.php?area=inn');
    // Two of the lines a player said, by a tap on the words of one and on the portrait of the other; a tap on the name opens the bio instead.
    const others = (await page.$$eval('.rz-mrow', (all) => all.map((e, n) => [n, e.matches('.rz-comment-own, .rz-comment-game')]).filter(([, own]) => !own).map(([n]) => n)));
    const boxes = await page.$$('.rz-mrow'), tap = async (n, selector) => (await boxes[n].$(selector)).click();
    await tap(others[0], '.rz-comment-text'); await tap(others[1], '.rz-comment-portrait');
    check(`${kind}: a tap on a row ticks it`, [await page.$$eval('.rz-mrow input:checked', (all) => all.length), await page.$eval(bar, (e) => e.textContent.trim())], [2, scripts ? 'Delete 2' : 'Delete']);
    await tap(others[1], '.rz-comment-text');
    check(`${kind}: and another takes it off`, [await page.$$eval('.rz-mrow input:checked', (all) => all.length), await page.$eval(bar, (e) => e.textContent.trim())], [1, scripts ? 'Delete 1' : 'Delete']);
    await tap(others[1], '.rz-comment-text');
    await page.fill('#reason', ' ');
    check(`${kind}: a ban without a reason`, [await pressed(page, 'button[name=delnban]'), await page.$$eval('.rz-mrow input:checked', (all) => all.length), await page.$eval(bar, (e) => e.textContent.trim()), await page.$eval('#reason', (e) => e.getAttribute('aria-invalid')), await said()],
      [400, 2, scripts ? 'Delete 2' : 'Delete', 'true', []]);
    await measured(page, kind, 'unreasoned', sizes);
    await phone();
    await page.fill('#reason', 'Rude, by the crawl.');
    check(`${kind}: with one`, [await pressed(page, 'button[name=delnban]'), page.url().replace(base, ''), (await said()).length, /^2 lines are deleted\./.test((await said())[0])], [200, 'moderate.php?area=inn', 1, true]);
    await measured(page, kind, 'banned', sizes);
    await phone('moderate.php?op=audit');
    await page.click('.rz-mrow:first-child .rz-comment-text');
    check(`${kind}: one of the record's`, await page.$eval(bar, (e) => e.textContent.trim()), scripts ? 'Put 1 Back' : 'Put Back');
    check(`${kind}: put back`, [await pressed(page, bar), await said()], [200, ['1 line is back in its place.']]);
    await measured(page, kind, 'returned', sizes);
    // Every press of a row's button, with the question where one asks.
    for (const [name, path, button, asks, done] of [['bio', 'bios.php', 'Block', true, /bio is blocked/], ['motto', MOTTOS, 'Block Motto', true, /motto is blocked/], ['links', MOTTOS, 'Clear Links', true, /links are cleared/],
      ['kept', BOARD, 'Keep It', false, /^Kept/], ['taken', BOARD, 'Take It Down', false, /^Taken down/], ['put', BOARD + 'audit', 'Put It Back', false, /^Put back/]]) {
      await phone(path);
      if (button === 'Keep It') await page.click('.rz-smore > summary');
      if (button === 'Take It Down') { await page.click('.rz-sopens > summary'); await page.fill('.rz-sopens[open] input[name=reason]', 'By the crawl.'); }
      await pressed(page, (button === 'Take It Down' ? '.rz-sopens[open] ' : '') + `button:text-is("${button}")`);
      if (asks) {
        await measured(page, kind, name + '-question', sizes);
        await phone();
        await pressed(page, '.rz-ask button');
      }
      check(`${kind}: ${button}`, [(await said()).length, done.test((await said())[0])], [1, true]);
      await measured(page, kind, name + '-done', sizes);
    }
    // Back as it was, for the next time.
    for (const path of ['bios.php', MOTTOS]) { await phone(path); check(`${kind}: Unblock`, [await pressed(page, 'form[action*="userid=2"] button:text-is("Unblock")'), (await said()).length], [200, 1]); }
    if (!scripts) return;
    for (const [width, height] of [[390, 844], [844, 390], [1280, 800]]) {
      await page.setViewportSize({ width, height });
      await page.goto(base + 'moderate.php');
      await page.focus('.rz-sfind button');
      const under = [];
      let steps = 0, inside = false;
      for (const key of ['Tab', 'Shift+Tab']) for (let n = 0; n < 150; n++) {
        await page.keyboard.press(key);
        const at = await page.evaluate(() => { const e = document.activeElement, bar = document.querySelector('.rz-ssave'), t = (e.type === 'checkbox' ? e.closest('label') : e).getBoundingClientRect(), r = e.getBoundingClientRect(), b = bar.getBoundingClientRect();
          return { inside: !!e.closest('form:has(.rz-mrows)'), bar: bar.contains(e), over: r.top < b.bottom && r.bottom > b.top + 1, seen: b.bottom <= innerHeight + 1 && b.top < innerHeight, name: (e.getAttribute('aria-label') || e.textContent).trim().slice(0, 20) }; });
        if (at.bar || (inside && !at.inside)) break;
        inside = at.inside;
        if (!at.inside) continue;
        steps++;
        if (at.over || !at.seen) under.push(`${key} ${at.name}`);
      }
      check(`the bar at ${width} x ${height}: over 120 steps`, [steps > 120, under], [true, []]);
    }
  };
  // The petitions', the bans' and the points' presses (maintenance task 77), each page looked at after it. What a press takes, the seed gives
  // back: crawl-again.php.
  const cases = async (page, kind, sizes, scripts) => {
    const said = () => page.$$eval('.rz-donenote', (all) => all.map((e) => e.textContent.trim()));
    const phone = async (path) => { await page.setViewportSize({ width: 390, height: 844 }); if (path) await page.goto(base + path); };
    const why = (id) => page.$eval(`#${id}-wrong`, (e) => e.textContent.trim());
    check(`${kind}: the cases, once more`, await (await page.request.post(base + 'crawl-again.php')).text(), 'ok');
    // From the list, back on it.
    for (const [name, button, is] of [['taken-on', 'Take It', /now Being Worked On\.$/], ['closed-now', 'Close', /is closed\. It is deleted after 7 days\.$/]]) {
      await phone('viewpetition.php');
      await page.click('.rz-srow:has(form[action*="id=1&"]) .rz-smore > summary');
      if (button === 'Take It') await measured(page, kind, 'petition-more', sizes);
      await phone();
      check(`${kind}: ${button}`, [await pressed(page, `form[action*="id=1&"] button:text-is("${button}")`), page.url().replace(base, ''), (await said()).length, is.test((await said())[0])], [200, 'viewpetition.php?page=1', 1, true]);
      await measured(page, kind, name, sizes);
    }
    await phone(PETITION + '1');
    await page.selectOption('#rz-find-setstat', '4');
    check(`${kind}: Set`, [await pressed(page, 'form[action*="setstat"] button'), page.url().replace(base, ''), /now Escalated\.$/.test((await said())[0]), await page.inputValue('#rz-find-setstat')], [200, PETITION + '1', true, '4']);
    await measured(page, kind, 'set', sizes);
    // An answer: with nothing in it, too long, and sent. What was typed stays, an empty line before it too.
    const long = '\n' + 'W'.repeat(1100);
    for (const [name, words, status, line] of [['answer-empty', ' ', 400, 'Write something first.'], ['answer-long', long, 409, 'Your letter is 77 letters too long. Shorten it and send it again. Nothing was sent.']]) {
      await phone(PETITION + '1');
      await page.fill('#petition-answer', words);
      check(`${kind}: ${name}`, [await pressed(page, '.rz-sanswer button'), await why('petition-answer'), await page.inputValue('#petition-answer') === words], [status, line, true]);
      await measured(page, kind, name, sizes);
      await phone();
      await page.click('.rz-srefused a[href="#petition-answer"]');
      check(`${kind}: ${name}, the line at the top leads to the box`, await page.$eval('#petition-answer', (e) => e.matches(':target')), true);
    }
    await page.fill('#petition-answer', 'It is on its peg.');
    check(`${kind}: Send`, [await pressed(page, '.rz-sanswer button'), page.url().replace(base, ''), /^Your letter to .* is on its way\.$/.test((await said())[0]), await page.inputValue('#petition-answer'), await page.$$eval('.rz-comment-text', (all) => all.at(-1).textContent.trim())],
      [200, PETITION + '1', true, '', 'answered by mail.']);
    await measured(page, kind, 'answered', sizes);
    // The ban form: the box of the card that is chosen, and no other, with no script; what a refusal keeps; "Use This".
    const boxes = async () => [await page.isVisible('#ip'), await page.isVisible('#ban-id')];
    await phone(ADD);
    const first = await boxes();
    await page.click('label:has(#ban-type-id)');
    check(`${kind}: the box of the card that is chosen`, [first, await boxes()], [[true, false], [false, true]]);
    await page.fill('#duration', 'many');
    check(`${kind}: a refused ban`, [await pressed(page, '.rz-sban .rz-ssave button'), await why('ban-id'), await why('duration'), await why('ban-reason'), await boxes(), await page.inputValue('#duration')],
      [400, "Write a browser's number.", 'Use a whole number from 0 to 36500, with no commas.', 'Write a reason. A ban needs one.', [false, true], 'many']);
    await measured(page, kind, 'ban-refused', sizes);
    await phone(ADD + '&userid=2');
    await page.click('.rz-sline > summary');
    if (scripts) {
      const use = page.locator('[data-rz-fill="ban-id"]');
      await use.click();
      const browserBox = [await boxes(), await page.inputValue('#ban-id') === await use.getAttribute('data-rz-fill-value')];
      await page.locator('[data-rz-fill="ip"]').last().click();
      check(`${kind}: Use This`, [browserBox, await boxes(), await page.inputValue('#ip') === await page.locator('[data-rz-fill="ip"]').last().getAttribute('data-rz-fill-value')], [[[false, true], true], [true, false], true]);
    } else check(`${kind}: no Use This without a script`, await page.isVisible('[data-rz-fill]'), false);
    await page.check('#ipradio');
    await page.fill('#ip', '203.0.113.');
    await page.fill('#duration', '0');
    await page.fill('#ban-reason', 'By the crawl.');
    check(`${kind}: Ban`, [await pressed(page, '.rz-sban .rz-ssave button'), page.url().replace(base, ''), await said()], [200, BANS, ['The ban is set for good. It stops nobody yet.']]);
    await measured(page, kind, 'ban-saved', sizes);
    // "Lift" asks; two bans on one address go together.
    await phone(BANS);
    await pressed(page, 'form:has([name=ipfilter][value="192.0.2.7"]) button');
    check(`${kind}: Lift asks`, await page.$eval('.rz-ask', (e) => [e.querySelector('h2').textContent.trim(), /2 bans stand on it, and both go\./.test(e.textContent)]), ['Lift these bans?', true]);
    await measured(page, kind, 'lift', sizes);
    await phone();
    check(`${kind}: lifted`, [await pressed(page, '.rz-ask button'), await said()], [200, ['2 bans are lifted: The address 192.0.2.7']]);
    await measured(page, kind, 'lifted', sizes);
    // Points: refused, who a name fits, and given.
    await phone('donators.php');
    await page.fill('#donation-name', 'Nobody has this');
    check(`${kind}: refused points`, [await pressed(page, '.rz-ssave button'), await why('donation-name'), await page.inputValue('#donation-name')], [400, 'Nobody has that name.', 'Nobody has this']);
    await measured(page, kind, 'points-refused', sizes);
    await phone();
    await page.fill('#donation-name', 'CrawlPlayer');
    await page.fill('#donation-amt', '5');
    await page.fill('#donation-reason', kind === 'worst' ? 'W'.repeat(255) : 'Kind.');
    check(`${kind}: Next`, [await pressed(page, '.rz-ssave button'), await page.$$eval('.rz-srow button', (all) => all.map((e) => e.textContent.trim()))], [200, ['Give 5 Points']]);
    await measured(page, kind, 'points-who', sizes);
    await phone();
    check(`${kind}: given`, [await pressed(page, '.rz-srow button'), page.url().replace(base, ''), /has 5 more contributor points, \d+ in all\.$/.test((await said())[0])], [200, 'donators.php', true]);
    await measured(page, kind, 'points-given', sizes);
    await phone('donators.php');
    await page.fill('#donation-name', 'Crawl');
    await page.fill('#donation-amt', '-9999999');
    await pressed(page, '.rz-ssave button');
    check(`${kind}: past the last one`, [await page.$$eval('.rz-srow button', (all) => all.length), await page.$$eval('.rz-srow .rz-state', (all) => [...new Set(all.map((e) => e.textContent.trim()))])], [0, ["They don't have that many."]]);
    await measured(page, kind, 'points-past', sizes);
  };
  // The presses of Settings (maintenance task 78), each page looked at after it.
  const sets = async (page, kind, sizes, scripts) => {
    const phone = async (path) => { await page.setViewportSize({ width: 390, height: 844 }); if (path) await page.goto(base + path); };
    const said = () => page.$$eval('.rz-donenote', (all) => all.map((e) => e.textContent.trim())), why = (id) => page.$eval(`#rz-set-${id}-wrong`, (e) => e.textContent.trim());
    const save = '.rz-ssave button', bar = () => page.$eval('.rz-ssave-said', (e) => e.checkVisibility() ? e.textContent.trim() : null);
    // A line that holds a stored value it can't take stands open already.
    const fold = async (id) => { if (!(await page.isVisible('#rz-set-' + id))) await page.click(`.rz-sline:has(#rz-set-${id}) > summary`); };
    const at = (id) => page.waitForFunction((id) => { const e = document.getElementById(id), r = e.getBoundingClientRect(), b = document.querySelector('.rz-ssave').getBoundingClientRect(); return e.checkVisibility() && r.top >= 0 && r.top < b.top; }, id, { timeout: 3000 }).then(() => true, () => false);
    // The find, by its button; a row leads to its setting, in sight, its line open.
    await phone('configuration.php');
    await page.fill('#rz-find-find', 'fee BANK');
    check(`${kind}: the find`, [await pressed(page, '.rz-sfind button'), page.url().replace(base, ''), await page.$$eval('.rz-topics b', (all) => all.map((e) => e.textContent))], [200, FOUND + 'fee%20BANK', ['Fee for paying for a room from the bank']]);
    await pressed(page, '.rz-topics a');
    check(`${kind}: a row's setting, in sight`, [page.url().replace(base, ''), await page.$eval('#rz-set-innfee', (e) => e.closest('details').open), await at('rz-row-innfee')], [GROUP + 'play&set=innfee#rz-row-innfee', true, true]);
    await page.goto('about:blank');
    await page.goto(base + GROUP + 'play&set=innfee');
    check(`${kind}: its address alone`, await at('rz-set-innfee'), true);
    // What is not saved is counted, marked, and asked about by the browser.
    await phone(GROUP + 'play');
    if (scripts) {
      await fold('pvpday');
      const other = (await page.inputValue('#rz-set-pvpday')) === '4' ? '5' : '4', was = await page.inputValue('#rz-set-pvpday');
      const counts = [await bar()];
      await page.fill('#rz-set-pvpday', other); counts.push(await bar(), await page.$$eval('.rz-sunsaved', (all) => all.map((e) => e.textContent)));
      await page.selectOption('#rz-set-pvp', (await page.inputValue('#rz-set-pvp')) === '1' ? '0' : '1'); counts.push(await bar());
      const asked = []; page.once('dialog', (dialog) => { asked.push(dialog.type()); dialog.accept(); });
      await page.evaluate(() => { location.href = 'configuration.php'; }); await page.waitForURL(base + 'configuration.php');
      await phone(GROUP + 'play'); await fold('pvpday');
      await page.fill('#rz-set-pvpday', other); await page.fill('#rz-set-pvpday', was); counts.push(await bar(), await page.$$eval('.rz-sunsaved, .rz-schanged', (all) => all.length));
      check(`${kind}: what is not saved`, [counts, asked], [['Nothing changed yet', '1 change not saved', ['Unsaved'], '2 changes not saved', 'Nothing changed yet', 0], ['beforeunload']]);
    } else check(`${kind}: no count without a script`, await bar(), null);
    // Several refused at once, in lines that were closed.
    await phone(GROUP + 'play');
    await fold('turns'); await page.fill('#rz-set-turns', kind === 'worst' ? 'W'.repeat(200) : 'many');
    await fold('innfee'); await page.fill('#rz-set-innfee', 'some');
    await fold('pvpday'); await page.fill('#rz-set-pvpday', '11');
    check(`${kind}: refused`, [await pressed(page, save), await why('turns'), await why('innfee'), await why('pvpday'), await page.inputValue('#rz-set-pvpday'), await page.$$eval('.rz-sline[open]', (all) => all.length), scripts ? await bar() : null],
      [400, 'Use a whole number from 5 to 30, with no commas.', 'Use a whole number, or one with a percent sign after it, with no commas: -6 or 5%.', 'Use a whole number from 1 to 10, with no commas.', '11', 3, scripts ? '3 changes not saved' : null]);
    await measured(page, kind, 'settings-refused', sizes);
    await phone();
    await page.click('.rz-srefused a[href="#rz-set-innfee"]');
    check(`${kind}: the refusal's link leads to the box`, await at('rz-set-innfee'), true);
    await page.fill('#rz-set-turns', { ordinary: '12', worst: '13' }[kind] || '14'); await page.fill('#rz-set-innfee', { ordinary: '6%', worst: '7%' }[kind] || '8%'); await page.fill('#rz-set-pvpday', { ordinary: '5', worst: '6' }[kind] || '7');
    check(`${kind}: put right`, [await pressed(page, save), page.url().replace(base, ''), await said()], [200, GROUP + 'play', ['Saved: Forest fights per day and 2 more.']]);
    await measured(page, kind, 'settings-saved', sizes);
    // The question: two that ask, "Go Back", and "Save It"; one beside others, with the longest texts there are.
    await phone(GROUP + 'housekeeping');
    await page.fill('#rz-set-expirecontent', { ordinary: '170', worst: '171' }[kind] || '172'); await page.fill('#rz-set-expireoldacct', { ordinary: '40', worst: '41' }[kind] || '42');
    check(`${kind}: two that ask`, [await pressed(page, save), await page.$eval('.rz-ask h2', (e) => e.textContent), await page.$$eval('.rz-ask-name', (all) => all.length), await page.$$eval('.rz-ask button', (all) => all.map((e) => e.textContent))], [200, 'Save These Changes?', 2, ['Save It', 'Go Back']]);
    await measured(page, kind, 'settings-ask', sizes);
    await phone();
    check(`${kind}: Go Back`, [await pressed(page, '.rz-ask button[value=cancel]'), await said(), scripts ? await bar() : null], [200, ['Nothing was saved. What you typed is still here.'], scripts ? '2 changes not saved' : null]);
    await measured(page, kind, 'settings-back', sizes);
    await phone();
    await pressed(page, save);
    check(`${kind}: Save It`, [await pressed(page, '.rz-ask button[value=confirm]'), page.url().replace(base, ''), await said()], [200, GROUP + 'housekeeping', ['Saved: Delete comments and news older than this many days and 1 more.']]);
    await phone(GROUP + 'names');
    await page.fill('#rz-set-villagename', 'W'.repeat(25)); await page.fill('#rz-set-loginbanner', '<b>' + 'W'.repeat(240)); await page.fill('#rz-set-bard', '`4' + 'w'.repeat(200));
    check(`${kind}: one that asks beside two`, [await pressed(page, save), await page.$$eval('.rz-ask-also', (all) => all.length)], [200, 2]);
    await measured(page, kind, 'settings-ask-long', sizes);
    if (!scripts) return;
    // The save stays on the screen, and what gets the focus is never under it.
    for (const [width, height] of [[390, 844], [844, 390], [1280, 800]]) {
      await page.setViewportSize({ width, height });
      await page.goto(base + GROUP + 'play');
      await openLines(page);
      await page.focus('.rz-sline > summary');
      const under = [];
      let steps = 0;
      for (const key of ['Tab', 'Shift+Tab']) for (let n = 0; n < 90; n++) {
        await page.keyboard.press(key);
        const on = await page.evaluate(() => { const e = document.activeElement, bar = document.querySelector('.rz-ssave'), r = e.getBoundingClientRect(), b = bar.getBoundingClientRect();
          return { inside: !!e.closest('.rz-sform'), bar: bar.contains(e), over: r.top < b.bottom && r.bottom > b.top + 1, seen: b.bottom <= innerHeight + 1 && b.top < innerHeight, name: e.name || e.textContent.trim().slice(0, 20) }; });
        if (!on.inside || on.bar) break;
        steps++;
        if (on.over || !on.seen) under.push(`${key} ${on.name}`);
      }
      check(`a group's save at ${width} x ${height}: over 100 steps`, [steps > 100, under], [true, []]);
    }
  };
  // Maintenance task 78b: "Show" and every press on Modules, a module's settings, web maintenance's presses with its address, and account
  // mail's states. crawl-run.php puts a state there; no mail is sent. The module that comes and goes is Crazy Audrey's.
  const runs = async (page, kind, sizes, scripts) => {
    const phone = async (path) => { await page.setViewportSize({ width: 390, height: 844 }); if (path) await page.goto(base + path); };
    const said = () => page.$$eval('.rz-donenote', (all) => all.map((e) => e.textContent.trim())), here = () => page.url().replace(base, ''), asked = () => page.$eval('.rz-ask h2', (e) => e.textContent);
    const put = async (state) => check(`${kind}: put ${state}`, await (await page.request.post(base + 'crawl-run.php?state=' + state)).text(), 'ok');
    const pet = kind === 'ordinary' ? "Crazy Audrey's Petting Zoo" : 'W'.repeat(50), row = `.rz-srow:has(a[href*="module=crazyaudrey"])`;
    await put('on');
    await phone('modules.php');
    await page.selectOption('#rz-find-list', FOREST);
    check(`${kind}: "Show" a kind`, [await pressed(page, '.rz-sfind button'), here(), await page.inputValue('#rz-find-list')], [200, FOREST, FOREST]);
    // One of them: its question, the way back, and the answer.
    const more = async () => { if (!(await page.$(row + ' .rz-smore[open]'))) await page.click(row + ' .rz-smore > summary'); };
    await more();
    check(`${kind}: Turn Off asks`, [await pressed(page, row + ' .rz-smore a[href*="op=deactivate"]'), await asked()], [200, `Turn Off ${pet}?`]);
    await measured(page, kind, 'modules-ask-off', sizes);
    await phone();
    check(`${kind}: its way back`, [await pressed(page, '.rz-ask a.button'), here()], [200, FOREST]);
    await more(); await pressed(page, row + ' .rz-smore a[href*="op=deactivate"]');
    check(`${kind}: Turn Off`, [await pressed(page, '.rz-ask button'), here(), await said()], [200, FOREST, [`${pet} is off. Its settings and every player's preferences for it are kept.`]]);
    await measured(page, kind, 'modules-said', sizes);
    // Its settings, turned off; then a refusal, what was typed kept, and a save.
    await phone(OF + 'crazyaudrey&cat=Forest%20Specials');
    check(`${kind}: a module that is off says so`, await page.$$eval('.rz-warnline b', (all) => all.map((e) => e.textContent)), ['This module is turned off.']);
    const save = '.rz-ssave button', bar = () => page.$eval('.rz-ssave-said', (e) => e.checkVisibility() ? e.textContent.trim() : null), cost = { ordinary: '6', worst: '7' }[kind] || '8';
    await page.fill('#rz-set-cost', kind === 'worst' ? 'W'.repeat(200) : 'many'); await page.fill('#rz-set-gamedaysremaining', '1.5');
    check(`${kind}: what a module's form has not saved`, await bar(), scripts ? '2 changes not saved' : null);
    check(`${kind}: a module's refused save`, [await pressed(page, save), await page.$$eval('.rz-srefused a', (all) => all.length), await page.$$eval('[aria-invalid=true]', (all) => all.map((e) => e.name))], [400, 2, ['cost', 'gamedaysremaining']]);
    await measured(page, kind, 'module-refused', sizes);
    // The comma or the period stands right after the last letter of its name, however the name wraps.
    const apart = [];
    for (const [width, height] of sizes) {
      await page.setViewportSize({ width, height });
      apart.push(...await page.$$eval('.rz-srefused a', (all, width) => all.map((a) => { const range = document.createRange(); range.selectNodeContents(a.lastChild); const after = range.getBoundingClientRect(), name = [...a.firstChild.getClientRects()].pop();
        return Math.abs(after.left - name.right) < 2 && Math.abs(after.bottom - name.bottom) < 4 ? null : `${width}: ${a.textContent}`; }).filter(Boolean), width));
    }
    check(`${kind}: a name's comma or period is with it`, apart, []);
    await phone();
    await page.fill('#rz-set-cost', cost); await page.fill('#rz-set-gamedaysremaining', cost);
    check(`${kind}: a module's save`, [await pressed(page, save), here(), (await said()).map((line) => /^Saved: .+ and 1 more\.$/.test(line))], [200, OF + 'crazyaudrey&cat=Forest%20Specials', [true]]);
    await measured(page, kind, 'module-saved', sizes);
    await phone();
    check(`${kind}: its way out`, [await pressed(page, '.rz-wayout'), here()], [200, FOREST]);
    await more();
    check(`${kind}: Turn On`, [await pressed(page, row + ' .rz-smore form[action*="op=activate"] button'), await said()], [200, [`${pet} is on.`]]);
    // Several at once: none ticked, then all of them asked about, and the way back.
    const several = async () => { await phone(FOREST); await page.click('.rz-fold > summary'); };
    await several();
    check(`${kind}: none ticked`, [await pressed(page, '.rz-fold button[name=deactivate]'), await said()], [200, ['Nothing was ticked. Nothing was changed.']]);
    await several();
    const boxes = await page.$$('.rz-sticks label');
    for (const box of boxes) await box.click();
    await measured(page, kind, 'modules-ticked', sizes);
    await phone();
    check(`${kind}: Uninstall several asks`, [await pressed(page, '.rz-fold button[name=uninstall]'), await asked()], [200, `Uninstall These ${boxes.length} Modules?`]);
    await measured(page, kind, 'modules-ask-several', sizes);
    // Away, and back.
    await phone(FOREST); await more();
    check(`${kind}: Uninstall asks`, [await pressed(page, row + ' .rz-smore a[href*="op=uninstall"]'), await asked()], [200, `Uninstall ${pet}?`]);
    await measured(page, kind, 'modules-ask-uninstall', sizes);
    await phone();
    check(`${kind}: Uninstall`, [await pressed(page, '.rz-ask button'), await said()], [200, [`${pet} is uninstalled.`]]);
    await phone('modules.php?show=uninstalled');
    await page.click('.rz-fold > summary');
    await measured(page, kind, 'modules-out', sizes);
    await phone();
    check(`${kind}: Install`, [await pressed(page, '.rz-srow form[action*="module=crazyaudrey"] button'), here(), await said()], [200, 'modules.php?show=uninstalled', ["Crazy Audrey's Petting Zoo is installed. It's off until you turn it on."]]);
    await put('module');
    // Web maintenance: every way it stands, then its address, the page read again, and off.
    for (const state of ['never', 'failed', 'late', 'schedule', 'address']) { await put(state); await phone(WEB); await measured(page, kind, 'web-' + state, sizes); }
    await put('off'); await phone(WEB);
    const once = async (what) => {
      check(`${kind}: ${what}: the address once, its key and their labels`, await page.$$eval('.rz-once-copy', (all) => all.map((e) => [e.querySelector('label').textContent, /^(https?:.*webcron\.php\?key=)?[\w-]{43}$/.test(e.querySelector('input').value)])), [['The address', true], ['The key', true]]);
      if (!(await page.$('.rz-once-header details[open]'))) await page.click('.rz-once-header summary');
      check(`${kind}: ${what}: its buttons`, await page.$$eval('.rz-once-copy button', (all) => all.map((e) => e.checkVisibility())), [scripts, scripts]);
      if (scripts) {
        await page.click('.rz-once-copy button');
        check(`${kind}: ${what}: Copy It`, [await page.waitForFunction(() => document.querySelector('.rz-once-copy button').textContent === 'Copied', null, { timeout: 3000 }).then(() => true, () => false), await page.evaluate(() => navigator.clipboard.readText()) === await page.inputValue('#rz-webcron-address')], [true, true]);
      }
      await measured(page, kind, 'web-once-' + what, sizes);
    };
    check(`${kind}: web maintenance's Turn On`, await pressed(page, 'form[action$="webcron_on"] button'), 200);
    await once('turned on');
    check(`${kind}: the page read again`, [(await page.reload()).status(), await page.$$eval('.rz-once', (all) => all.length)], [409, 0]);
    await measured(page, kind, 'web-again', sizes);
    await phone(WEB);
    check(`${kind}: Make a New One asks`, [await pressed(page, 'form[action$="webcron_new"] button'), await asked()], [200, 'Make a New Address?']);
    await measured(page, kind, 'web-ask-new', sizes);
    await phone();
    check(`${kind}: Make a New One`, await pressed(page, '.rz-ask button'), 200);
    await once('made new');
    await phone(WEB);
    check(`${kind}: web maintenance's Turn Off asks`, [await pressed(page, 'form[action$="webcron_off"] button'), await asked()], [200, 'Turn Off Web Maintenance?']);
    await measured(page, kind, 'web-ask-off', sizes);
    await phone();
    check(`${kind}: web maintenance's Turn Off`, [await pressed(page, '.rz-ask button'), here(), await said()], [200, WEB, ["Web maintenance is off. The address doesn't work any more."]]);
    // Account mail: each way it stands; its switch and the staff's; a test that is not ready.
    for (const state of ['mail-none', 'mail-sent', 'mail-refused', 'mail-changed', 'mail-stopped', 'mail-ready']) { await put(state); await phone(LETTERS); await page.click('.rz-fold > summary'); await measured(page, kind, state, sizes); }
    await phone(LETTERS);
    check(`${kind}: account mail's Turn On`, [await pressed(page, 'form[action$="accountmail_on"] button'), (await said()).length, (await page.$eval('.rz-warnline', (e) => e.textContent)).startsWith('On.')], [200, 1, true]);
    await measured(page, kind, 'mail-on', sizes);
    await phone();
    check(`${kind}: Stop That`, [await pressed(page, 'form[action$="accountmail_staff_off"] button'), (await said()).length, await page.$$eval('form[action$="accountmail_staff_on"] button', (all) => all.map((e) => e.textContent))], [200, 1, ['Allow It']]);
    await pressed(page, 'form[action$="accountmail_staff_on"] button');
    check(`${kind}: account mail's Turn Off`, [await pressed(page, 'form[action$="accountmail_off"] button'), (await said()).length, (await page.$eval('.rz-warnline', (e) => e.textContent)).startsWith('Off.')], [200, 1, true]);
    await put('mail-none');
  };
  await look(page, 'ordinary', SIZES);
  // The first screen of a phone: Staff Home's first three rows; the log's find and its first three entries.
  await page.setViewportSize({ width: 390, height: 844 });
  const lows = async (path, selector) => { await page.goto(base + path); return page.$$eval(selector, (es) => es.slice(0, 3).map((e) => Math.round(e.getBoundingClientRect().bottom))); };
  const people = await lows(PARTS.accounts, '.rz-srow'), sought = await lows(PARTS.accounts, '.rz-sfind');
  const account = [...(await lows(PARTS.account, '#showformaccount-login')), ...(await lows(PARTS.account, '.rz-ssave button'))];
  const rows = await lows('superuser.php', '.rz-srow'), lines = await lows('gamelog.php', '.rz-slog > li'), find = await lows('gamelog.php', '.rz-sfind');
  result_first.push(...[['Staff Home, three rows', rows], ['the log, its find', find], ['the log, three entries', lines], ['Accounts, its find', sought], ['Accounts, three of them', people],
    ['an account, its first field and its save', account]].map(([what, at]) => `${what}: ${at.join(', ')}`));
  const where = await lows('moderate.php', '.rz-sfind'), reported = await lows('moderate.php', '.rz-srow'), talk = await lows('moderate.php', '.rz-mrow');
  const under = await page.$eval('.rz-ssave', (e) => Math.round(e.getBoundingClientRect().top));
  result_first.push(`Moderation, its choice: ${where.join(', ')}`, `Moderation, the board: ${reported.join(', ')}`, `Moderation, three lines: ${talk.join(', ')}, over the bar at ${under}`);
  check('Moderation\'s first screen at 390 x 844', [where.length, reported.length, talk.length, [...where, ...reported, ...talk].every((at) => at <= under), under < 844], [1, 1, 3, true, true]);
  check('the first screen at 390 x 844', [rows.length, lines.length, people.length, account.length, [...rows, ...find, ...lines, ...sought, ...people, ...account].every((at) => at <= 844)], [3, 3, 3, 2, true]);
  const petition = await lows('viewpetition.php', '.rz-srow'), asks = [...(await lows(PETITION + '1', '.rz-swords')), ...(await lows(PETITION + '1', 'form[action*="setstat"]'))], ban = await lows(BANS, '.rz-srow');
  const form = [...(await lows(ADD, '.rz-kinds')), ...(await lows(ADD, '#ip'))], points = await lows('donators.php', '#donation-name, #donation-amt');
  result_first.push(...[['Petitions, its first row', petition.slice(0, 1)], ["a petition's words and its status", asks], ['Bans, its first row', ban.slice(0, 1)], ["Add a Ban's cards and its first box", form], ['Contributor Points, "Who" and "How many"', points]].map(([what, at]) => `${what}: ${at.join(', ')}`));
  check('the first screens of maintenance task 77 at 390 x 844', [petition.length > 0, asks.length, ban.length > 0, form.length, points.length, [petition[0], ...asks, ban[0], ...form, ...points].every((at) => at <= 844)], [true, 2, true, 2, 2, true]);
  const groups = await page.goto(base + 'configuration.php') && await page.$$eval('.rz-topics > li', (all) => all.slice(0, 5).map((e) => Math.round(e.getBoundingClientRect().bottom))), setting = await lows('configuration.php', '.rz-sfind');
  const two = await lows(GROUP + 'day', '.rz-sset'), saves = await page.$eval('.rz-ssave', (e) => Math.round(e.getBoundingClientRect().top));
  result_first.push(`Settings, its find: ${setting.join(', ')}`, `Settings, five groups: ${groups.join(', ')}`, `Game Day, its two settings: ${two.join(', ')}, over the bar at ${saves}`);
  check('the first screens of maintenance task 78 at 390 x 844', [groups.length, two.length, [...setting, ...groups].every((at) => at <= 844), two.every((at) => at <= saves), saves < 844], [5, 2, true, true, true]);
  const ways = await lows(WEB, '.rz-srow'), steps4 = await page.goto(base + LETTERS) && await page.$$eval('.rz-srow', (all) => all.slice(0, 4).map((e) => Math.round(e.getBoundingClientRect().bottom)));
  const kinds = [...(await lows('modules.php', '.rz-sfind')), ...(await lows('modules.php', '.rz-srow'))], bound = await lows(OF + 'crazyaudrey', '.rz-sset'), keeps = await page.$eval('.rz-ssave', (e) => Math.round(e.getBoundingClientRect().top));
  result_first.push(...[['Modules, "Show" and three rows', kinds], ["a module's three settings", bound], ['over its bar at', [keeps]], ["Web Maintenance's two ways", ways], ["Account Mail's four steps", steps4]].map(([what, at]) => `${what}: ${at.join(', ')}`));
  check('the first screens of maintenance task 78b at 390 x 844', [kinds.length, bound.length, ways.length, steps4.length, [...kinds, ...ways, ...steps4.slice(0, 3)].every((at) => at <= 844), bound.every((at) => at <= keeps), keeps < 844], [4, 3, 2, 4, true, true, true]);
  await answers(page, 'ordinary', SIZES, true);
  await moderates(page, 'ordinary', SIZES, true);
  await cases(page, 'ordinary', SIZES, true);
  await sets(page, 'ordinary', SIZES, true);
  await runs(page, 'ordinary', SIZES, true);
  // The worst: an address of 2,000 letters, an entry with no space in it, names of 25 wide letters, numbers of seven figures.
  const answer = await (await page.request.post(base + 'crawl-set.php')).text();
  check('the worst rows', answer, 'ok');
  await look(page, 'worst', SIZES);
  await answers(page, 'worst', SIZES, false);
  await moderates(page, 'worst', SIZES, true);
  await cases(page, 'worst', SIZES, true);
  await sets(page, 'worst', SIZES, true);
  await runs(page, 'worst', SIZES, true);
  // With scripts off: the same, and each line opens with a press.
  const plain = await open({ javaScriptEnabled: false });
  // What the presses took off is there again.
  check('the worst rows, once more', await (await page.request.post(base + 'crawl-set.php')).text(), 'ok');
  await look(plain, 'no script', [[390, 844], [1280, 800]]);
  await answers(plain, 'no script', [[390, 844], [1280, 800]], false);
  await moderates(plain, 'no script', [[320, 640], [390, 844], [1280, 800]], false);
  await cases(plain, 'no script', [[320, 640], [390, 844], [1280, 800]], false);
  await sets(plain, 'no script', [[320, 640], [390, 844], [1280, 800]], false);
  await runs(plain, 'no script', [[320, 640], [390, 844], [1280, 800]], false);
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
  // With nothing on any of the moderator's pages, the petitions, the bans or the points.
  check('nothing left', await (await page.request.post(base + 'crawl-none.php')).text(), 'ok');
  // Signed in again: the session with scripts off took this one's place.
  const last = await open({});
  await look(last, 'nothing', SIZES, { ...MODERATES, petitions: 'viewpetition.php!', bans: BANS, soon: BANS + '&duration=1+week', 'ban-player': ADD + '&userid=2!', points: 'donators.php' });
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
