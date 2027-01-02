// Maintenance task 13 (TESTS 8): the staff shell at phone width with scripts off. Run by staff_shell.py, which installs
// the game, starts it (tap_targets.py's harness) and checks the result; CI has no browser, so this is a local check
// (CLAUDE.md, "No test may skip in CI").
//
// 1. Every staff page an administrator reaches by links from Staff home, at 390 x 844 with scripts off: the page is no
//    wider than the screen (the document's scroll width), it is in the shell, the Menu is closed with its summary a
//    44px tap target, and the navigation inside it is not shown.
// 2. The Menu with scripts off, by the real path (no crawl header): the village's Staff home link; on Staff home a tap
//    on Menu opens it and shows its entries; a tap on Settings opens the Settings page, its Menu closed again; there a
//    tap on Menu and on Back to the Game reaches the village.
// 3. At 1440 x 900 with scripts off, Staff home shows its navigation with the Menu closed, the summary hidden.
// node staff-shell.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_STAFF_PICTURES;
const ADMIN = ['CrawlAdmin', 'Synthetic crawl admin password'], PLAYER = ['CrawlPlayer', 'Synthetic crawl player password'];
// MAINT8A's inventory of scripts only staff can open, and a module's admin pages.
const STAFF = /^(superuser|user|viewpetition|moderate|bios|donators|untranslated|titleedit|creatures|taunt|masters|mounts|companions|weaponeditor|armoreditor|badword|modules|configuration|referers|stats|gamelog|looteditor)\.php|^runmodule\.php\?(?=.*(?:act=editor|manage=true|op=names))/;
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
const signIn = async (page, who = ADMIN) => {
  await page.goto(base + 'home.php');
  await page.fill('input[name=name]', who[0]);
  await page.fill('input[name=password]', who[1]);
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
const BOARD = 'runmodule.php?module=criersboard&op=staff', SAID = 'moderate.php?op=said', PLAYERS = 'moderate.php?op=pages';
const MODERATES = { waits: 'moderate.php', moderation: SAID, older: SAID + '&area=&comscroll=1', place: SAID + '&area=inn', hall: SAID + '&area=clan-1', silent: SAID + '&area=veterans', refused: SAID + '&area=nowhere',
  deletions: 'moderate.php?op=audit', mine: 'moderate.php?op=audit&moderator=1', players: PLAYERS, board: BOARD, opened: BOARD + '!', boards: BOARD + 'audit' };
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
// And of maintenance task 80: the lists of creatures, masters, weapons and armor, their finds, one of each and a new one, a copy, and what is
// gone and not there. crawl-world.php makes a creature (901) and a weapon (901) of a host's without a name, which `worlds` below begins with.
const WORLD = { creatures: 'creatures.php', 'creatures-all': 'creatures.php?level=all&page=2', 'creatures-found': 'creatures.php?level=1&q=hank', 'creatures-elsewhere': 'creatures.php?level=2&q=silence', 'creatures-none': 'creatures.php?level=all&q=' + 'W'.repeat(120),
  'creatures-empty': 'creatures.php?level=40', creature: 'creatures.php?op=edit&creatureid=234!', loneliness: 'creatures.php?op=edit&creatureid=134', bandit: 'creatures.php?op=edit&creatureid=320!', nameless: 'creatures.php?op=edit&creatureid=901', 'creature-new': 'creatures.php?op=add&level=3!',
  'creature-copy': 'creatures.php?op=add&from=320&level=14!', 'creature-gone': 'creatures.php?op=edit&creatureid=99999&level=1', 'creature-bad': 'creatures.php?op=other', 'creature-get': 'creatures.php?op=save&level=1', masters: 'masters.php', master: 'masters.php?op=edit&id=1!',
  'master-new': 'masters.php?op=edit&id=0!', weapons: 'weaponeditor.php', 'weapons-none': 'weaponeditor.php?level=13', 'weapons-far': 'weaponeditor.php?level=2147483647', weapon: 'weaponeditor.php?op=edit&id=5&level=0', 'weapon-new': 'weaponeditor.php?op=add&level=13',
  armor: 'armoreditor.php?level=12', 'one-armor': 'armoreditor.php?op=edit&id=5&level=0', 'armor-new': 'armoreditor.php?op=add&level=1' };
// And of maintenance task 81: the lists of mounts, companions and drinks, one of each with every line open and with its first alone, a new one, and what is
// gone and not there. crawl-things.php makes one of each of a host's without a name (91). Multiple Cities is on for them, for its line on each.
const DRINKS = 'runmodule.php?module=drinks&act=editor';
const THINGS = { mounts: 'mounts.php', mount: 'mounts.php?op=edit&id=1', 'mount-open': 'mounts.php?op=edit&id=1!', 'mount-nameless': 'mounts.php?op=edit&id=91!', 'mount-new': 'mounts.php?op=add!', 'mount-gone': 'mounts.php?op=edit&id=9999', 'mount-bad': 'mounts.php?op=other',
  companions: 'companions.php', companion: 'companions.php?op=edit&id=1', 'companion-open': 'companions.php?op=edit&id=1!', 'companion-nameless': 'companions.php?op=edit&id=91!', 'companion-new': 'companions.php?op=add!', 'companion-gone': 'companions.php?op=edit&id=9999', 'companion-get': 'companions.php?op=save&id=1',
  drinks: DRINKS, drink: DRINKS + '&op=edit&drinkid=1', 'drink-open': DRINKS + '&op=edit&drinkid=1' + '!', 'drink-nameless': DRINKS + '&op=edit&drinkid=91' + '!', 'drink-new': DRINKS + '&op=add' + '!', 'drink-gone': DRINKS + '&op=edit&drinkid=9999', 'drink-bad': DRINKS + '&op=other' };
// And of maintenance task 82: the lists of titles and taunts, the taunts' find, one of each and a new one, "Give", what is gone and not there, and Rude Words, its
// lines closed and open. crawl-words.php makes a title (901) and a taunt (901) of a host's own that no form would save.
const WORDS = { titles: 'titleedit.php', title: 'titleedit.php?op=edit&id=1', 'title-wordless': 'titleedit.php?op=edit&id=901', 'title-new': 'titleedit.php?op=add', 'title-gone': 'titleedit.php?op=edit&id=99999', 'title-bad': 'titleedit.php?op=other', 'title-get': 'titleedit.php?op=save&id=1',
  give: 'titleedit.php?op=reset', taunts: 'taunt.php', 'taunts-open': 'taunt.php!', 'taunts-found': 'taunt.php?q=revenge', 'taunts-none': 'taunt.php?q=' + 'W'.repeat(120), taunt: 'taunt.php?op=edit&tauntid=1!', 'taunt-stray': 'taunt.php?op=edit&tauntid=901', 'taunt-new': 'taunt.php?op=edit',
  'taunt-gone': 'taunt.php?op=edit&tauntid=99999', words: 'badword.php', 'words-open': 'badword.php!', 'words-bad': 'badword.php?op=other', 'words-get': 'badword.php?op=add' };
// And of maintenance task 82b: a message and a poll, papers like the T's page, Bounties, and Texts to Translate with one text of its own. crawl-notices.php makes
// what is on them. A key of an address of a text is half its hash.
const KEY = (words) => require('crypto').createHash('sha256').update(words).digest('hex').slice(0, 32), TEXT = (part, words, op = 'text', more = '') => `untranslated.php?op=${op}&ns=${part}&text=${KEY(words)}${more}`;
const BOUNTIES = 'runmodule.php?module=dag&manage=true', BOUNTY = (words) => `${BOUNTIES}&op=viewbounties&${words}`, MESSAGE = 'motd.php?op=add', POLL = 'motd.php?op=addpoll';
const NOTICES = (part) => ({ 'paper-message': MESSAGE, 'paper-message-change': MESSAGE + '&id=901', 'paper-message-gone': MESSAGE + '&id=99999', 'paper-poll': POLL, 'paper-poll-change': MESSAGE + '&id=902', 'paper-bad': 'motd.php?op=other', 'paper-get': 'motd.php?op=del&id=901',
  bounties: BOUNTIES, 'bounties-closed': BOUNTY('type=3'), 'bounties-all': BOUNTY('type=1&page=2'), 'bounties-found': BOUNTY('type=1&q=Crawl'), 'bounties-none': BOUNTY('type=2&q=' + 'W'.repeat(60) + 'z'), 'bounties-bad': BOUNTY('type=9'), 'bounties-get': `${BOUNTIES}&op=cleanup`,
  texts: 'untranslated.php', 'texts-part': `untranslated.php?op=list&ns=${part}`, 'texts-page-2': `untranslated.php?op=list&ns=${part}&page=2`, 'texts-nothing': 'untranslated.php?op=list&ns=nowhere', 'texts-bad': 'untranslated.php?op=other',
  text: TEXT(part, 'You have %s gold.'), 'text-lines': TEXT(part, 'Two\nlines'), 'text-long': TEXT(part, '<b>' + `Some words of it, ${'W'.repeat(60)} `.repeat(800).slice(0, 60000)), 'text-done': TEXT(part, 'Done 00'), 'text-gone': TEXT(part, 'Nobody has it'), 'paper-text': `translatortool.php?u=${part}&t=You%20have%20%25s%20gold.`,
  'paper-text-done': `translatortool.php?u=${part}&t=Done%2000`, 'paper-text-none': 'translatortool.php' });
// What is wrong with the page at this size: too wide, something cut, a target too small, text too faint, a box with no label.
const wrong = (page, inside = '.rz-main') => page.evaluate((inside) => {
  const found = [];
  // The box of a post's three dots reaches into the card's padding, so that the dots end where the words do; nothing else of it may stand out.
  for (const dots of document.querySelectorAll('.rz-post-more')) dots.style.marginRight = '0';
  if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
  const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
  const main = document.querySelector(inside);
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
}, inside);
const parts = async (browser) => {
  const steps = [], messages = [];
  const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });
  const open = async (options = {}, who = ADMIN, acct = '1') => {
    // What "Copy It" puts on the clipboard is read back from it.
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, permissions: ['clipboard-read', 'clipboard-write'], ...options });
    const page = await context.newPage();
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of 40[03459]/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(page.url() + ' ' + m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    await signIn(page, who);
    await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': acct });
    return page;
  };
  const page = await open();
  const openLines = (page) => page.$$eval('.rz-sfolds > details, .rz-sopens, .rz-sline, .rz-srow:first-child .rz-smore:has(.rz-smore-line, form[action*="setstat"])', (all) => all.forEach((e) => { e.open = true; }));
  const measured = async (page, kind, name, sizes) => {
    await page.evaluate(() => document.fonts.ready.then(() => true));
    // The drinks' pages are looked at in the player's frame too, whose own parts other checks look at.
    const player = kind.startsWith('player') || name.startsWith('paper-');
    const found = (await page.$(player ? '.rz-main-player' : '.rz-staffnav')) ? [] : [`not in the frame it belongs in: ${page.url().replace(base, '')}`];
    for (const [width, height] of sizes) {
      await page.setViewportSize({ width, height });
      for (const line of await wrong(page, player ? '.rz-content' : '.rz-main')) found.push(`${width}: ${line}`);
      if (pictures) await page.screenshot({ path: `${pictures}/${kind}-${name}-${width}.png`, fullPage: true });
    }
    check(`${kind}: ${name} at ${sizes.length} sizes`, found, []);
  };
  const look = async (page, kind, sizes, all = { ...PARTS, ...MODERATES, ...CASES, ...SETTINGS, ...RUNS, ...WORLD }) => {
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
  // The moderator's presses: what a tap ticks, what the button says, a press without a reason, one with a ban, what is put back, a player's words, motto and links, and
  // the board, each page looked at after it.
  const moderates = async (page, kind, sizes, scripts) => {
    const row = (name) => `.rz-mrow:has(.rz-comment-name:text("${name}"))`, bar = '.rz-ssave button';
    const said = () => page.$$eval('.rz-donenote', (all) => all.map((e) => e.textContent.trim()));
    const phone = async (path) => { await page.setViewportSize({ width: 390, height: 844 }); if (path) await page.goto(base + path); };
    await phone(SAID + '&area=inn');
    // Two of the lines a player said, by a tap on the words of one and on the portrait of the other; a tap on the name opens the bio instead.
    const others = (await page.$$eval('.rz-mrow', (all) => all.map((e, n) => [n, e.matches('.rz-comment-own, .rz-comment-game')]).filter(([, own]) => !own).map(([n]) => n)));
    const boxes = await page.$$('.rz-mrow'), tap = async (n, selector) => (await boxes[n].$(selector)).click();
    await tap(others[0], '.rz-comment-text'); await tap(others[1], '.rz-comment-portrait');
    check(`${kind}: a tap on a row ticks it`, [await page.$$eval('.rz-mrow input:checked', (all) => all.length), await page.$eval(bar, (e) => e.textContent.trim())], [2, scripts ? 'Take Down 2' : 'Take Down']);
    await tap(others[1], '.rz-comment-text');
    check(`${kind}: and another takes it off`, [await page.$$eval('.rz-mrow input:checked', (all) => all.length), await page.$eval(bar, (e) => e.textContent.trim())], [1, scripts ? 'Take Down 1' : 'Take Down']);
    await tap(others[1], '.rz-comment-text');
    await page.fill('#rz-why', ' ');
    check(`${kind}: a ban without a reason`, [await pressed(page, 'button[name=delnban]'), await page.$$eval('.rz-mrow input:checked', (all) => all.length), await page.$eval(bar, (e) => e.textContent.trim()), await page.$eval('#rz-why', (e) => e.getAttribute('aria-invalid')), await said()],
      [400, 2, scripts ? 'Take Down 2' : 'Take Down', 'true', []]);
    await measured(page, kind, 'unreasoned', sizes);
    await phone();
    await page.fill('#rz-why', 'Rude, by the crawl.');
    check(`${kind}: with one`, [await pressed(page, 'button[name=delnban]'), page.url().replace(base, ''), (await said()).length, /^2 lines are taken down\./.test((await said())[0])], [200, SAID + '&area=inn', 1, true]);
    await measured(page, kind, 'banned', sizes);
    await phone('moderate.php?op=audit');
    check(`${kind}: put back, a button a row`, [await pressed(page, '.rz-modrows > li:first-child button:text-is("Put It Back")'), (await said()).length, /^Back in its place\./.test((await said())[0])], [200, 1, true]);
    await measured(page, kind, 'returned', sizes);
    // Every press of a row's button, with the question where one asks.
    // What a player put on their page, a part at a time: the box under "Take It Down", which opens with no script too.
    for (const part of ['words', 'motto', 'links']) {
      await phone(PLAYERS);
      const row = '#rz-page-2';
      await page.click(row + ' .rz-modopen > summary');
      const boxes = await page.$$(row + ' .rz-modticks input');
      for (const box of boxes) if (await box.isChecked() !== ((await box.getAttribute('name')) === `part[${part}]`)) await box.click();
      await page.fill(row + ' input[name=why]', 'By the crawl.');
      check(`${kind}: the ${part} taken down`, [await pressed(page, row + ' .rz-modask button:text-is("Take It Down")'), (await said()).length, /^Taken down\./.test((await said())[0])], [200, 1, true]);
      await measured(page, kind, part + '-done', sizes);
    }
    for (const [name, path, button, done] of [['kept', BOARD, 'Keep It', /^Kept/], ['taken', BOARD, 'Take It Down', /^Taken down/], ['put', BOARD + 'audit', 'Put It Back', /^Put back/]]) {
      await phone(path);
      if (button === 'Keep It') await page.click('.rz-smore > summary');
      if (button === 'Take It Down') { await page.click('.rz-sopens > summary'); await page.fill('.rz-sopens[open] input[name=reason]', 'By the crawl.'); }
      await pressed(page, (button === 'Take It Down' ? '.rz-sopens[open] ' : '') + `button:text-is("${button}")`);
      check(`${kind}: ${button}`, [(await said()).length, done.test((await said())[0])], [1, true]);
      await measured(page, kind, name + '-done', sizes);
    }
    // Back as it was, for the next time.
    for (const part of ['words', 'motto']) { await phone(PLAYERS); check(`${kind}: Let Them Write Again`, [await pressed(page, `form:has(input[name=what][value="${part}:2"]) button:text-is("Let Them Write Again")`), (await said()).length], [200, 1]); }
    if (!scripts) return;
    for (const [width, height] of [[390, 844], [844, 390], [1280, 800]]) {
      await page.setViewportSize({ width, height });
      await page.goto(base + SAID);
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
    check(`${kind}: Lift asks`, await page.$eval('.rz-ask', (e) => [e.querySelector('h2').textContent.trim(), /2 bans stand on it, and both go\./.test(e.textContent)]), ['Lift These Bans?', true]);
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
    check(`${kind}: Save It`, [await pressed(page, '.rz-ask button[value=confirm]'), page.url().replace(base, ''), await said()], [200, GROUP + 'housekeeping', ["Saved: Delete closed rooms' talk, and news, older than this many days and 1 more."]]);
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
  // Maintenance task 80: each list with "More" open, its find and its choice; and one of each kind refused, changed meanwhile, saved, added,
  // copied and deleted. crawl-world.php puts the four tables back, at their worst after the ordinary ones, and changes them meanwhile.
  const worlds = async (page, kind, sizes) => {
    const phone = async (path) => { await page.setViewportSize({ width: 390, height: 844 }); if (path) await page.goto(base + path); };
    const here = () => page.url().replace(base, ''), said = () => page.$$eval('.rz-donenote', (all) => all.map((e) => e.textContent.trim())), save = '.rz-ssave button';
    const put = async (state) => check(`${kind}: put ${state}`, await (await page.request.post(base + 'crawl-world.php?state=' + state)).text(), 'ok');
    const wrongs = () => page.$$eval('[aria-invalid=true], fieldset.rz-badfield input:first-of-type', (all) => all.map((e) => e.name)), stored = () => page.$$eval('.rz-swhy', (all) => all.length);
    // A name of its own each time, and at the worst the longest: fifty wide letters.
    const name = kind === 'ordinary' ? 'Ordinary <i>Thing</i>' : ('W'.repeat(47) + kind.slice(0, 3)).slice(0, 50), long = kind === 'ordinary' ? 'A line of its own.' : 'W'.repeat(120);
    await put(kind === 'ordinary' ? 'again' : 'worst');
    for (const [list, path] of [['creatures', 'creatures.php'], ['masters', 'masters.php'], ['weapons', 'weaponeditor.php'], ['armor', 'armoreditor.php']]) {
      await phone(path);
      await page.click('.rz-srow:first-child .rz-smore > summary');
      const box = await page.$eval('.rz-smore > div', (e) => { const r = e.getBoundingClientRect(); return [e.checkVisibility(), r.left >= 0, r.right <= innerWidth]; });
      check(`${kind}: "More" on ${list}`, box, [true, true, true]);
      await measured(page, kind, list + '-more', sizes);
    }
    // The find, pressed.
    await phone('creatures.php');
    await page.fill('#rz-find-q', 'silence'); await page.selectOption('#rz-find-level', '1');
    check(`${kind}: Find`, [await pressed(page, '.rz-sfind button'), here(), await page.$$eval('.rz-srow', (all) => all.length), await page.textContent('.rz-snote-links a')], [200, 'creatures.php?level=1&q=silence', 0, 'Show them all']);
    check(`${kind}: Show them all`, [await pressed(page, '.rz-snote-links a'), await page.$$eval('.rz-srow', (all) => all.length)], [200, 2]);
    await phone('weaponeditor.php');
    await page.selectOption('#rz-find-level', '13');
    check(`${kind}: Show`, [await pressed(page, '.rz-sfind button'), here()], [200, 'weaponeditor.php?level=13']);
    // One of each: refused, then changed by somebody else, then saved.
    for (const [what, path, list, boxes, wrong] of [
      ['creature', 'creatures.php?op=edit&creatureid=234', 'creatures.php?level=5', { creaturename: ['', name], creatureweapon: ['W'.repeat(51), name], creaturelose: ['W'.repeat(121), long], creaturewin: ['W'.repeat(121), long] }, 4],
      ['master', 'masters.php?op=edit&id=1', 'masters.php', { name: ['', name], weapon: ['W'.repeat(51), name], lose: ['%w 5%', long], win: ['W'.repeat(121), long] }, 4],
      ['weapon', 'weaponeditor.php?op=edit&id=5&level=0', 'weaponeditor.php?level=0', { weaponname: ['', name] }, 1], ['armor', 'armoreditor.php?op=edit&id=5&level=0', 'armoreditor.php?level=0', { armorname: ['W'.repeat(51), name] }, 1]]) {
      await phone(path);
      const fill = async (n) => { for (const [box, values] of Object.entries(boxes)) await page.fill(`[name=${box}]`, values[n]); };
      await fill(0);
      check(`${kind}: a ${what} refused`, [await pressed(page, save), await wrongs(), await page.$$eval('.rz-srefused a', (all) => all.length)], [400, Object.keys(boxes), wrong]);
      await measured(page, kind, what + '-refused', sizes);
      await phone();
      await fill(1);
      if (what === 'creature') await page.selectOption('[name=creaturelevel]', '5');
      await put('meanwhile&of=' + what);
      check(`${kind}: a ${what} changed meanwhile`, [await pressed(page, save), await wrongs(), (await stored()) > 0, await page.inputValue(`[name=${Object.keys(boxes)[0]}]`)], [409, [], true, name]);
      await measured(page, kind, what + '-meanwhile', sizes);
      await phone();
      check(`${kind}: a ${what} saved`, [await pressed(page, save), here(), (await said()).map((line) => line.startsWith('Saved: '))], [200, list, [true]]);
      await measured(page, kind, what + '-saved', sizes);
    }
    // Both boxes of the bandit who is sent to the graveyard, the line of the second open.
    await phone('creatures.php?op=edit&creatureid=320');
    await page.selectOption('[name=lives]', 'graveyard');
    check(`${kind}: the bandit in the graveyard`, [await pressed(page, save), await page.$$eval('.rz-srefused a span', (all) => all.map((e) => e.textContent)), await page.$eval('.rz-sline', (e) => e.open), await page.$$eval('.rz-set-refused', (all) => all.filter((e) => e.checkVisibility()).length)],
      [400, ['Lives in', 'How it fights'], true, 2]);
    await measured(page, kind, 'bandit-refused', sizes);
    // The link at the top leads to its box, which stands in sight over the bar.
    await phone();
    await page.click('.rz-srefused a[href="#creature-lives"]');
    const at = await page.$eval('#creature-lives', (e) => { const r = e.getBoundingClientRect(), bar = document.querySelector('.rz-ssave').getBoundingClientRect(); return [r.top > 0, r.bottom <= bar.top]; });
    check(`${kind}: a refused box in sight`, at, [true, true]);
    // A new one, and the first of a set.
    await phone('weaponeditor.php?level=13');
    check(`${kind}: Add One`, [await pressed(page, '.rz-titleact'), await page.textContent('.rz-title')], [200, 'A New Weapon']);
    await page.fill('[name=weaponname]', name);
    check(`${kind}: the first of a set`, [await pressed(page, save), here(), (await said()).map((line) => line.startsWith('Added: ') && line.endsWith("It's the only one players with 13 dragon kills or more are sold."))], [200, 'weaponeditor.php?level=13', [true]]);
    await measured(page, kind, 'weapon-added', sizes);
    // Deleted: the last of its set, and the only master of his level.
    for (const [what, list, row] of [['weapon', 'weaponeditor.php?level=13', '.rz-srow'], ['master', 'masters.php', '.rz-srow:nth-child(2)'], ['creature', 'creatures.php?level=5', '.rz-srow']]) {
      await phone(list);
      await page.click(row + ' .rz-smore > summary');
      check(`${kind}: Delete asks: ${what}`, [await pressed(page, row + ' .rz-smore form button'), /^Delete .+\?$/.test(await page.textContent('.rz-ask h2'))], [200, true]);
      await measured(page, kind, what + '-ask', sizes);
      await phone();
      check(`${kind}: deleted: ${what}`, [await pressed(page, '.rz-ask button'), here(), (await said()).map((line) => line.startsWith('Deleted: '))], [200, list, [true]]);
      if (what === 'master') { await phone('masters.php'); await measured(page, kind, 'masters-missing', sizes); }
    }
    await put('again');
  };
  // Maintenance task 82: titles, taunts and rude words. crawl-words.php puts the three tables back, at their worst after the ordinary ones, changes them
  // meanwhile, turns the filter off, stores words it can't use, and gives players titles that aren't theirs.
  const tongues = async (page, kind, sizes) => {
    const phone = async (path) => { await page.setViewportSize({ width: 390, height: 844 }); if (path) await page.goto(base + path); };
    const here = () => page.url().replace(base, ''), said = () => page.$$eval('.rz-donenote', (all) => all.map((e) => e.textContent.trim())), save = '.rz-ssave button';
    const put = async (state) => check(`${kind}: put ${state}`, await (await page.request.post(base + 'crawl-words.php?state=' + state)).text(), 'ok');
    const wrongs = () => page.$$eval('[aria-invalid=true]', (all) => all.map((e) => e.name)), plain = kind === 'ordinary';
    // Words of its own each time, and at the worst the longest: a title of 25 wide letters, a taunt of 2,000 with no space, a word of 120.
    const own = plain ? 'A <i>title</i>' : ('W'.repeat(22) + kind.slice(0, 3)), taunt = plain ? '`5"Mine," says `4%W`5.' : '`4<b>' + 'W'.repeat(2000) + kind, word = plain ? 'zyqqx*' : 'z' + 'W'.repeat(116) + kind.slice(0, 3);
    await put(plain ? 'again' : 'worst');
    await look(page, kind, sizes, WORDS);
    for (const path of ['titleedit.php', 'taunt.php']) {
      await phone(path);
      await page.click('.rz-srow:first-child .rz-smore > summary');
      const box = await page.$eval('.rz-smore > div', (e) => { const r = e.getBoundingClientRect(); return [e.checkVisibility(), r.left >= 0, r.right <= innerWidth]; });
      check(`${kind}: "More" on ${path}`, box, [true, true, true]);
      await measured(page, kind, path.replace('.php', '-more'), sizes);
    }
    await phone('taunt.php');
    await page.fill('#rz-find-q', '%W');
    check(`${kind}: Find in the words`, [await pressed(page, '.rz-sfind button'), here(), await page.$$eval('.rz-srow', (all) => all.length > 5)], [200, 'taunt.php?q=%25W', true]);
    for (const [what, path, list, boxes, values] of [['title', 'titleedit.php?op=edit&id=1', 'titleedit.php', ['dk', 'male', 'female'], [['two', '', 'W'.repeat(26)], ['3', own, own]]], ['taunt', 'taunt.php?op=edit&tauntid=1', 'taunt.php', ['taunt'], [['5% off'], [taunt]]]]) {
      const fill = async (n) => { for (const [place, box] of boxes.entries()) await page.fill(`[name=${box}]`, values[n][place]); };
      for (const [name, at] of [[what, path], [what + '-new', what === 'title' ? 'titleedit.php?op=add' : 'taunt.php?op=edit']]) {
        await phone(at);
        await fill(0);
        check(`${kind}: ${name} refused`, [await pressed(page, save), await wrongs(), await page.$$eval('.rz-srefused a', (all) => all.length)], [400, boxes, boxes.length]);
        await measured(page, kind, name + '-refused', sizes);
        await phone();
        await fill(1);
        if (name === what) {
          await put('meanwhile&of=' + what);
          check(`${kind}: ${name} changed meanwhile`, [await pressed(page, save), await wrongs(), await page.$$eval('.rz-swhy', (all) => all.length), await page.inputValue(`[name=${boxes.at(-1)}]`)], [409, [], boxes.length, values[1].at(-1)]);
          await measured(page, kind, name + '-meanwhile', sizes);
          await phone();
        }
        check(`${kind}: ${name} saved`, [await pressed(page, save), here(), (await said()).map((line) => line.split(':')[0])], [200, list, [name === what ? 'Saved' : 'Added']]);
        await measured(page, kind, name + '-saved', sizes);
      }
      await phone(path);
      await measured(page, kind, what + '-filled', sizes);
      // The one that was added is the last of the taunts; the first of the titles is a host's own of -5 kills.
      await phone(list);
      const row = what === 'title' ? '.rz-srow:nth-child(2)' : '.rz-srow:last-child';
      await page.click(row + ' .rz-smore > summary');
      check(`${kind}: Delete asks: ${what}`, [await pressed(page, row + ' .rz-smore form button'), /^Delete .+\?$/.test(await page.textContent('.rz-ask h2'))], [200, true]);
      await measured(page, kind, what + '-ask', sizes);
      await phone();
      check(`${kind}: deleted: ${what}`, [await pressed(page, '.rz-ask button'), here(), (await said()).map((line) => line.split(':')[0])], [200, list, ['Deleted']]);
      await measured(page, kind, what + '-deleted', sizes);
    }
    await put('missing');
    await phone('titleedit.php');
    check(`${kind}: no title for no kills`, await page.$$eval('.rz-warnline', (all) => all.length), 1);
    await measured(page, kind, 'titles-missing', sizes);
    // "Give": stopped halfway, on from there, and with nobody left.
    for (const [name, state, heads, warned] of [['stopped', 'stop', ['No Title Changed'], 1], ['given', 'go', ['3 Titles Changed', 'Left as They Were'], 0], ['nobody', '', ['No Title Changed', 'Left as They Were'], 0]]) {
      if (state) await put(state);
      await phone('titleedit.php?op=reset');
      check(`${kind}: Give, ${name}`, [await pressed(page, '.rz-ask button'), await page.$$eval('.rz-shead h2', (all) => all.map((e) => e.textContent)), await page.$$eval('.rz-warnline', (all) => all.length)], [200, heads, warned]);
      await measured(page, kind, 'give-' + name, sizes);
    }
    // Rude Words: a try that passes, one that is masked and one that is saved; each box refused, added to and taken from; the find; words it can't use; and off.
    const box = (id) => `.rz-swordform:has(#${id})`;
    for (const [name, typed, first] of [['passes', 'a fine day for ale', 'Passes.'], ['masked', plain ? 'An orc in a torch, orcs' : `orc ${'W'.repeat(120)}orc torch ${'orc'.repeat(40)}`, 'Masked.'], ['saved', 'a `4torch`0', 'Passes.']]) {
      await phone('badword.php');
      await page.fill('#badword-test', typed);
      check(`${kind}: Try, ${name}`, [await pressed(page, box('badword-test') + ' button'), here(), await page.textContent('.rz-swordtried b'), await page.inputValue('#badword-test')], [200, 'badword.php?op=test', first, typed]);
      await measured(page, kind, 'words-try-' + name, sizes);
    }
    for (const [id, bad] of [['badword-nasty', plain ? 'bad(' : 'W'.repeat(119) + '('], ['badword-good', plain ? 'two words' : 'W '.repeat(60)]]) {
      const [add, remove] = [box(id) + ' button', box(id) + ' button[formaction]'];
      await phone('badword.php');
      await page.fill('#' + id, bad);
      check(`${kind}: ${id} refused`, [await pressed(page, add), await wrongs(), await page.inputValue('#' + id)], [400, ['word'], bad]);
      await measured(page, kind, id + '-refused', sizes);
      await phone();
      await page.click('.rz-srefused a');
      await page.fill('#' + id, word);
      check(`${kind}: ${id} added`, [await pressed(page, add), here(), (await said())[0].startsWith('Added: z')], [200, 'badword.php', true]);
      await measured(page, kind, id + '-added', sizes);
      await phone();
      await page.fill('#' + id, word);
      check(`${kind}: ${id} removed`, [await pressed(page, remove), here(), (await said())[0].startsWith('Removed: z')], [200, 'badword.php', true]);
    }
    for (const [name, q] of [['found', 'orc'], ['nothing', 'W'.repeat(119) + 'z']]) {
      await phone('badword.php');
      const line = '.rz-sline:has(#badword-find)', closed = await page.$eval(line, (e) => [e.open, !e.querySelector('.rz-swordlist').checkVisibility()]);
      await page.click(line + ' > summary');
      await page.fill('#badword-find', q);
      check(`${kind}: Find a word, ${name}`, [closed, await pressed(page, box('badword-find') + ' button'), here(), await page.$$eval('.rz-sline', (all) => all.map((e) => e.open))], [[false, true], 200, 'badword.php?op=find', [true, true]]);
      await measured(page, kind, 'words-' + name, sizes);
    }
    await put('broken');
    await phone('badword.php');
    check(`${kind}: words it can't use`, await page.$$eval('.rz-sunread .rz-srow', (all) => all.length), 5);
    await measured(page, kind, 'words-broken', sizes);
    await phone();
    check(`${kind}: one of them removed`, [await pressed(page, '.rz-sunread button'), await page.$$eval('.rz-sunread .rz-srow', (all) => all.length), (await said()).length], [200, 4, 1]);
    await put('off');
    await phone('badword.php');
    await page.fill('#badword-test', 'an orc');
    check(`${kind}: the filter off`, [await pressed(page, box('badword-test') + ' button'), await page.$$eval('.rz-warnline', (all) => all.length)], [200, 2]);
    await measured(page, kind, 'words-off', sizes);
    await put('again');
  };
  // Maintenance task 82b: messages, polls, bounties and translating. crawl-notices.php puts what they show there, at its worst after the ordinary, or changes it.
  const notices = async (page, kind, sizes) => {
    const phone = async (path) => { await page.setViewportSize({ width: 390, height: 844 }); if (path) await page.goto(base + path); };
    const here = () => page.url().replace(base, '').replace(/[?&]c=[-\d]+$/, ''), said = () => page.$$eval('.rz-donenote', (all) => all.map((e) => e.textContent.trim().split(':')[0])), save = '.rz-ssave .rz-button-primary';
    const put = async (state) => check(`${kind}: put ${state}`, await (await page.request.post(base + 'crawl-notices.php?state=' + state)).text(), 'ok');
    const wrongs = () => page.$$eval('[aria-invalid=true]', (all) => all.map((e) => e.name)), plain = kind === 'ordinary', part = plain ? 'crawlpart' : 'W'.repeat(255);
    const title = plain ? "The <b>north</b> gate `4isn't`0 \\ safe" : 'W'.repeat(200), words = plain ? 'Stay \\ in.\n`^Until dawn.' : '<i>`4' + 'W'.repeat(1000), answer = (n) => plain ? `Answer ${n} \\ <b>` : 'W'.repeat(198) + String(n).padStart(2, '0');
    // A press in the middle of the screen, clear of the phone's bar at the foot of a paper.
    const tap = async (selector) => { await page.locator(selector).first().evaluate((e) => e.scrollIntoView({ block: 'center' })); return pressed(page, selector); };
    await put(plain ? 'again' : 'worst');
    for (const [name, path] of Object.entries(NOTICES(part))) { await page.goto(base + path); await measured(page, kind, name, sizes); }
    // A message: refused in both boxes, looked at first, changed meanwhile, posted and saved.
    for (const [name, path] of [['message-new', MESSAGE], ['message', MESSAGE + '&id=901']]) {
      const fill = async (one, two) => { await page.fill('[name=subject]', one); await page.fill('[name=body]', two); };
      await phone(path);
      await fill(' `4', '');
      check(`${kind}: ${name} refused`, [await tap(save), await wrongs(), await page.$$eval('.rz-srefused a', (all) => all.length)], [400, ['subject', 'body'], 2]);
      await measured(page, kind, `paper-${name}-refused`, sizes);
      await phone();
      await fill(title, words);
      for (let n = 0; n < 2; n++) check(`${kind}: ${name} looked at, ${n}`, [await tap('button[name=preview]'), await page.inputValue('[name=subject]'), await page.inputValue('[name=body]'), await page.$$eval('.rz-motd-seen .rz-motd', (all) => all.length)], [200, title, words, 1]);
      await measured(page, kind, `paper-${name}-seen`, sizes);
      await phone();
      if (name === 'message') {
        await put('meanwhile&of=message');
        check(`${kind}: ${name} changed meanwhile`, [await tap(save), await wrongs(), await page.$$eval('.rz-swhy', (all) => all.length), await page.inputValue('[name=subject]')], [409, [], 2, title]);
        await measured(page, kind, `paper-${name}-meanwhile`, sizes);
        await phone();
      }
      check(`${kind}: ${name} posted`, [await tap(save), here(), await said()], [200, 'motd.php', [name === 'message' ? 'Saved' : 'Posted']]);
      await measured(page, kind, `paper-${name}-posted`, sizes);
    }
    // A poll: refused with everything typed, five more boxes until there are a hundred, posted, and asked about.
    await phone(POLL);
    await page.fill('[name="opt[]"] >> nth=0', answer(1));
    await page.fill('[name=body]', words);
    check(`${kind}: a poll refused`, [await tap(save), await wrongs(), await page.inputValue('[name=body]'), await page.inputValue('[name="opt[]"] >> nth=0')], [400, ['subject', ...Array(5).fill('opt[]')], words, answer(1)]);
    await measured(page, kind, 'paper-poll-refused', sizes);
    await phone();
    await page.fill('[name="opt[]"] >> nth=4', answer(5));
    for (let count = 10; count <= 100; count += 5) {
      if (count > 15 && !plain) break;
      const found = [await tap('button[name=more]'), await page.$$eval('[name="opt[]"]', (all) => all.length), await page.inputValue('[name="opt[]"] >> nth=4'), page.url().split('#')[1]];
      if (count === 10 || count === 100) check(`${kind}: ${count} answers`, found, [200, count, answer(5), `motd-poll-opt-${count - 4}`]);
    }
    if (plain) check(`${kind}: no more than a hundred`, await page.$$eval('button[name=more]', (all) => all.length), 0);
    await measured(page, kind, 'paper-poll-more', sizes);
    await phone();
    await page.fill('[name=subject]', title);
    check(`${kind}: a poll posted`, [await tap(save), here(), await said(), await page.$$eval('.rz-motd-poll >> nth=0', (all) => all.map((e) => e.querySelectorAll('.rz-poll-row').length))], [200, 'motd.php', ['Posted'], [2]]);
    await measured(page, kind, 'paper-poll-posted', sizes);
    await phone();
    check(`${kind}: Delete asks: a poll`, [await tap('form[action*="op=del&id="] button'), await page.textContent('.rz-ask h2')], [200, 'Delete This Poll?']);
    await measured(page, kind, 'paper-poll-ask', sizes);
    await phone();
    check(`${kind}: deleted: a poll`, [await tap('.rz-ask button'), here(), await said()], [200, 'motd.php', ['Deleted']]);
    // Bounties: the find, one set, refused and for several, closed, and the closed ones cleared.
    const open = BOUNTIES, form = '.rz-seditor';
    await phone(open);
    await page.fill('#rz-find-q', 'Crawl');
    await page.selectOption('#rz-find-show', '1');
    check(`${kind}: Find a bounty`, [await tap('.rz-sfind button'), here()], [200, BOUNTY('type=1&q=Crawl')]);
    await phone(open);
    await page.fill('[name=contractname]', plain ? '<b>nobody</b>' : 'W'.repeat(120));
    await page.fill('[name=amount]', plain ? '1,000' : '9'.repeat(60));
    check(`${kind}: a bounty refused`, [await tap(form + ' button.rz-button-primary, ' + form + ' button[type=submit]'), await wrongs()], [400, ['contractname', 'amount']]);
    await measured(page, kind, 'bounty-refused', sizes);
    await phone();
    const [one] = await page.$$eval('.rz-srow:last-child b', (all) => all.map((e) => e.textContent));
    await page.fill('[name=contractname]', 'CrawlPlayer');
    await page.fill('[name=amount]', '1000000000');
    check(`${kind}: too much gold on one player`, [await tap(form + ' button[type=submit]'), await wrongs(), one.length > 0], [400, ['amount'], true]);
    await measured(page, kind, 'bounty-too-much', sizes);
    await phone();
    await page.fill('[name=contractname]', plain ? 'a' : 'w');
    await page.fill('[name=amount]', '7');
    check(`${kind}: several players`, [await tap(form + ' button[type=submit]'), await page.$$eval('.rz-srow form', (all) => all.length > 1)], [200, true]);
    await measured(page, kind, 'bounty-several', sizes);
    await phone();
    check(`${kind}: one of them`, [await tap('.rz-srow >> nth=0 >> button'), here(), await said()], [200, open, ['Set']]);
    await measured(page, kind, 'bounty-set', sizes);
    await phone();
    check(`${kind}: Close asks`, [await tap('.rz-srow >> nth=0 >> button'), /^Close the Bounty on .+\?$/.test(await page.textContent('.rz-ask h2'))], [200, true]);
    await measured(page, kind, 'bounty-ask', sizes);
    await phone();
    check(`${kind}: closed`, [await tap('.rz-ask button'), here(), await said()], [200, open, ['Closed']]);
    check(`${kind}: Clear asks`, [await tap('form[action*="op=cleanup"] button'), await page.textContent('.rz-ask h2')], [200, 'Clear the Closed Bounties?']);
    await measured(page, kind, 'bounty-clear', sizes);
    await phone();
    check(`${kind}: cleared`, [await tap('.rz-ask button'), here(), await said(), await page.$$eval('form[action*="op=cleanup"]', (all) => all.length)], [200, open, ['Cleared'], 0]);
    await measured(page, kind, 'bounty-cleared', sizes);
    // Translating: "Show", one text refused, saved with the next one opened, skipped, changed meanwhile and deleted.
    const list = `untranslated.php?op=list&ns=${part}`;
    await phone('untranslated.php');
    await page.selectOption('#rz-find-ns', part);
    check(`${kind}: Show a part`, [await tap('.rz-sfind button'), page.url().includes(`ns=${part}`), await page.$$eval('.rz-srow a', (all) => all.length > 3)], [200, true, true]);
    await phone(TEXT(part, 'You have %s gold.'));
    await page.fill('[name=trans]', (plain ? '' : words) + 'Du %s %s.');
    check(`${kind}: a mark too many`, [await tap(save), await wrongs(), await page.textContent('.rz-set-refused')], [400, ['trans'], 'The text has 1 mark such as %s, and this asks for 2. Write %% for a % of its own.']);
    await measured(page, kind, 'text-refused', sizes);
    await phone();
    await page.fill('[name=trans]', (plain ? '' : words) + 'Du %s.');
    check(`${kind}: saved, and the next one`, [await tap('button[name=next]'), here() !== list && here().startsWith('untranslated.php?op=text'), await said()], [200, true, ['Saved']]);
    await measured(page, kind, 'text-next', sizes);
    await phone(TEXT('zcrawl', 'The last one'));
    check(`${kind}: skipped, with none after it`, [await tap('.rz-sacts a'), here(), await said()], [200, 'untranslated.php?op=list&ns=zcrawl', []]);
    await phone(TEXT(part, 'Done 00'));
    await page.fill('[name=trans]', title);
    await put('meanwhile&of=text');
    check(`${kind}: a text changed meanwhile`, [await tap(save), await wrongs(), await page.$$eval('.rz-swhy', (all) => all.length), await page.inputValue('[name=trans]')], [409, [], 1, title]);
    await measured(page, kind, 'text-meanwhile', sizes);
    await phone();
    check(`${kind}: a text saved`, [await tap(save), here(), await said()], [200, list, ['Saved']]);
    await measured(page, kind, 'text-saved', sizes);
    await phone(TEXT(part, 'Done 00'));
    check(`${kind}: Delete asks: a translation`, [await tap('.rz-sacts button'), await page.textContent('.rz-ask h2')], [200, 'Delete This Translation?']);
    await measured(page, kind, 'text-ask', sizes);
    await phone();
    check(`${kind}: deleted: a translation`, [await tap('.rz-ask button'), here(), await said()], [200, list, ['Deleted']]);
    // The T over the village: its page is a paper, whatever is done there the way out leads back to that page, and a link of it goes on.
    await phone('untranslated.php');
    check(`${kind}: the T's turned on`, [await tap('form[action*=tlinks] button'), await page.textContent('form[action*=tlinks] button')], [200, 'Turn Off']);
    await phone('village.php');
    const village = await page.textContent('.rz-title'), t = page.locator('a.t, a.thot').first(), to = await t.getAttribute('href');
    check(`${kind}: a T has no window`, [await t.getAttribute('target'), to.startsWith('translatortool.php?u=')], [null, true]);
    await page.goto(base + to);
    await measured(page, kind, 'paper-t', sizes);
    await phone();
    await page.fill('[name=trans]', '');
    check(`${kind}: the T's page refused`, [await tap(save), await wrongs()], [400, ['trans']]);
    await page.click('.rz-wayout');
    await page.waitForLoadState();
    check(`${kind}: back at the village`, await page.textContent('.rz-title'), village);
    await phone('untranslated.php');
    check(`${kind}: the T's turned off`, [await tap('form[action*=tlinks] button'), await page.textContent('form[action*=tlinks] button')], [200, 'Turn On']);
    if (!plain) { await put('none'); for (const [name, path] of [['bounties-empty', open], ['texts-empty', 'untranslated.php'], ['paper-motd-empty', 'motd.php']]) { await page.goto(base + path); await measured(page, kind, name, sizes); } }
    await put('again');
  };
  // Maintenance task 81: mounts, companions and drinks. crawl-things.php puts the rows, what the modules keep for them and who owns what back as they were,
  // at their worst, or changed by somebody else meanwhile.
  const things = async (page, kind, sizes, frame = 'staff') => {
    const player = frame === 'player', called = player ? 'player, ' + kind : kind;
    const phone = async (path) => { await page.setViewportSize({ width: 390, height: 844 }); if (path) await page.goto(base + path); };
    const here = () => page.url().replace(base, ''), said = () => page.$$eval('.rz-donenote', (all) => all.map((e) => e.textContent.trim())), save = '.rz-ssave button';
    const put = async (state) => check(`${called}: put ${state}`, await (await page.request.post(base + 'crawl-things.php?state=' + state)).text(), 'ok');
    const wrongs = () => page.$$eval('[aria-invalid=true]', (all) => all.map((e) => e.name)), bad = () => page.$$eval('.rz-sline:has([aria-invalid=true]), .rz-sline:has(.rz-swhy)', (all) => all.every((e) => e.open));
    const name = kind === 'worst' ? 'W'.repeat(50) : `Ordinary <i>Thing</i> ${kind.slice(0, 2)}`, short = kind === 'worst' ? 'W'.repeat(25) : `<b>Ale</b> \`4${kind.slice(0, 2)}`, long = kind === 'worst' ? 'W'.repeat(120) : 'A line of its own.';
    const kinds = [
      ['mount', 'mounts.php', 'mounts.php?op=edit&id=1', { mountname: ['', name], mountcostgems: ['1,000', '7'], buff_rounds: ['0', '21'], buff_atkmod: ['much', '1.3'], buff_roundmsg: ['W'.repeat(4097), long], 'cities-extratravel': ['two', '2'] }, ['Give Me One', 'Stop Selling', 'Sell It']],
      ['companion', 'companions.php', 'companions.php?op=edit&id=1', { name: ['', name], maxhitpoints: ['-40', '30'], dyingtext: ['W'.repeat(256), long] }, ['Take It Along', 'Stop Hiring It Out', 'Hire It Out']],
      ['drink', DRINKS, DRINKS + '&op=edit&drinkid=1', { name: ['W'.repeat(26), short], costperlevel: ['-1', '12'], buffrounds: ['0', '9'], buffatkmod: ['-1', '1.5'], buffroundmsg: ['W'.repeat(76), kind === 'worst' ? 'W'.repeat(75) : long] }, ['Stop Serving It', 'Serve It']],
    ].filter(([what]) => !player || what === 'drink');
    await put(kind === 'worst' ? 'worst' : 'again');
    for (const [thing, path] of Object.entries(THINGS)) {
      if (player && !thing.startsWith('drink')) continue;
      await page.goto(base + path.replace(/!$/, ''));
      if (path.endsWith('!')) await openLines(page);
      await measured(page, called, thing, sizes);
    }
    for (const [what, list, one, boxes, presses] of kinds) {
      // The list, with "More" open on that one's row, a mount's owners in it.
      const stands = () => page.$$eval('.rz-srow', (all, one) => all.findIndex((e) => e.querySelector('a.rz-srow-text').getAttribute('href') === one), one);
      await phone(list);
      await page.click(`.rz-srow >> nth=${await stands()} >> .rz-smore > summary`);
      check(`${called}: "More" on ${what}s`, await page.$eval('.rz-smore[open] > div', (e) => { const r = e.getBoundingClientRect(); return [e.checkVisibility(), r.left >= 0, r.right <= innerWidth]; }), [true, true, true]);
      await measured(page, called, what + 's-more', sizes);
      // Refused in a box of nearly every line, whose lines open and say so; then changed by somebody else; then saved.
      await phone(one);
      const fill = async (n) => { await openLines(page); for (const [box, values] of Object.entries(boxes)) await page.fill(`[name="${box}"]`, values[n]); };
      await fill(0);
      check(`${called}: a ${what} refused`, [await pressed(page, save), await wrongs(), await page.$$eval('.rz-srefused a', (all) => all.length), await bad()], [400, Object.keys(boxes), Object.keys(boxes).length, true]);
      await measured(page, called, what + '-refused', sizes);
      // The link at the top leads to its box, in sight over what stands at the foot of the page.
      await phone();
      await page.click('.rz-srefused a:last-of-type');
      check(`${called}: a refused box of a ${what} in sight`, await page.$$eval('.rz-srefused a', (all) => { const e = document.querySelector(all[all.length - 1].getAttribute('href')), r = e.getBoundingClientRect(), bar = document.querySelector('.rz-ssave').getBoundingClientRect(); return [r.top >= 0, r.top < bar.top]; }), [true, true]);
      await fill(1);
      await put('meanwhile&of=' + what);
      check(`${called}: a ${what} changed meanwhile`, [await pressed(page, save), await wrongs(), await page.$$eval('.rz-swhy', (all) => all.length) > 0, await bad(), await page.inputValue(`[name=${Object.keys(boxes)[0]}]`)], [409, [], true, true, Object.values(boxes)[0][1]]);
      await measured(page, called, what + '-meanwhile', sizes);
      await phone();
      check(`${called}: a ${what} saved`, [await pressed(page, save), here(), (await said()).map((line) => line.startsWith('Saved: '))], [200, list, [true]]);
      await measured(page, called, what + '-saved', sizes);
      // Each press under "More", by its words.
      for (const press of presses) {
        await phone(list);
        const at = await stands();
        await page.click(`.rz-srow >> nth=${at} >> .rz-smore > summary`);
        check(`${called}: "${press}"`, [await pressed(page, `.rz-srow >> nth=${at} >> .rz-smore form button:text-is("${press}")`), here(), (await said()).length], [200, list, 1]);
        if (press === presses[0]) await measured(page, called, what + '-pressed', sizes);
      }
      // Turned off, asked about and deleted.
      await phone(list);
      const last = async (label) => { const n = await page.$$eval('.rz-srow', (all) => all.length); await page.click(`.rz-srow >> nth=${n - 1} >> .rz-smore > summary`); return pressed(page, `.rz-srow >> nth=${n - 1} >> .rz-smore form button:text-is("${label}")`); };
      if (what !== 'drink') { await last(presses[1]); await phone(list); }
      check(`${called}: Delete asks: ${what}`, [await last('Delete'), /^Delete .+\?$/.test(await page.textContent('.rz-ask h2'))], [200, true]);
      await measured(page, called, what + '-ask', sizes);
      await phone();
      check(`${called}: deleted: ${what}`, [await pressed(page, '.rz-ask button'), here(), (await said()).map((line) => line.startsWith('Deleted: '))], [200, list, [true]]);
      // A new one: nothing typed, and then its name alone. In the player's frame the way out stands beside the title, and "Add One" is the page's first thing.
      await phone(list);
      check(`${called}: Add One: ${what}`, [await pressed(page, player ? '.rz-letteracts .rz-button-primary' : '.rz-titleact'), await page.textContent('.rz-title')], [200, 'A New ' + what[0].toUpperCase() + what.slice(1)]);
      check(`${called}: a new ${what} without a name`, [await pressed(page, save), await wrongs()], [400, [Object.keys(boxes)[0]]]);
      await page.fill(`[name=${Object.keys(boxes)[0]}]`, Object.values(boxes)[0][1]);
      check(`${called}: a new ${what}`, [await pressed(page, save), here(), (await said()).map((line) => /^Added: .+ It isn't (for sale|for hire|on tap) yet\.$/.test(line))], [200, list, [true]]);
      await measured(page, called, what + '-added', sizes);
    }
    await put('off');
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
  const reported = await lows('moderate.php', '.rz-srow'), where = await lows(SAID, '.rz-sfind'), talk = await lows(SAID, '.rz-mrow');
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
  const beasts = [...(await lows('creatures.php', '.rz-sfind')), ...(await lows('creatures.php', '.rz-srow'))], sets3 = [...(await lows('weaponeditor.php', '.rz-sfind')), ...(await lows('weaponeditor.php', '.rz-srow'))], three = await lows('masters.php', '.rz-srow');
  const first3 = await lows('creatures.php?op=edit&creatureid=234', '.rz-sfield'), stands = await page.$eval('.rz-ssave', (e) => Math.round(e.getBoundingClientRect().top));
  result_first.push(...[['Creatures, its find and three rows', beasts], ['Masters, three rows', three], ['Weapons, "Show" and three rows', sets3], ["a creature's three boxes", first3], ['over its bar at', [stands]]].map(([what, at]) => `${what}: ${at.join(', ')}`));
  check('the first screens of maintenance task 80 at 390 x 844', [beasts.length, three.length, sets3.length, [...beasts, ...three, ...sets3].every((at) => at <= 844), first3.slice(0, 2).every((at) => at <= stands), stands < 844], [4, 3, 4, true, true, true]);
  await (await page.request.post(base + 'crawl-things.php?state=again')).text();
  const steeds = await lows('mounts.php', '.rz-srow'), folds = await lows('mounts.php?op=edit&id=1', '.rz-sfield'), foot = await page.$eval('.rz-ssave', (e) => Math.round(e.getBoundingClientRect().top)), ales = await lows(DRINKS, '.rz-srow');
  result_first.push(...[['Mounts, three rows', steeds], ["a mount's three boxes", folds], ['over its bar at', [foot]], ['Drinks, three rows', ales]].map(([what, at]) => `${what}: ${at.join(', ')}`));
  check('the first screens of maintenance task 81 at 390 x 844', [steeds.length, ales.length, [...steeds, ...ales].every((at) => at <= 844), folds.slice(0, 2).every((at) => at <= foot), foot < 844], [3, 3, true, true, true]);
  await (await page.request.post(base + 'crawl-words.php?state=again')).text();
  const called = await lows('titleedit.php', '.rz-srow'), taunted = [...(await lows('taunt.php', '.rz-sfind')), ...(await lows('taunt.php', '.rz-srow'))], rude = await lows('badword.php', '.rz-swordform .rz-sfind-row');
  result_first.push(...[['Titles, three rows', called], ['Taunts, their find and three rows', taunted], ['Rude Words, "Try" and its two boxes', rude.slice(0, 2)]].map(([what, at]) => `${what}: ${at.join(', ')}`));
  check('the first screens of maintenance task 82 at 390 x 844', [called.length, taunted.length, rude.length > 1, [...called, ...taunted.slice(0, 3), ...rude.slice(0, 2)].every((at) => at <= 844)], [3, 4, true, true]);
  await (await page.request.post(base + 'crawl-notices.php?state=again')).text();
  const heads = [...(await lows(BOUNTIES, '.rz-sfind')), ...(await lows(BOUNTIES, '.rz-srow'))], said = [...(await lows(MESSAGE, '.rz-sfield')), ...(await lows(MESSAGE, '.rz-ssave'))], asked = await lows(POLL, '.rz-sfield'), waits = await lows('untranslated.php', '.rz-srow, .rz-sfind'), oneText = await lows(TEXT('crawlpart', 'You have %s gold.'), '.rz-sfield');
  result_first.push(...[['Bounties, their find and three rows', heads], ['a message, its two boxes and its save', said], ['a poll, its first boxes', asked], ['Texts to Translate, its line, the switch and "Show"', waits], ['One Text, its three lines', oneText]].map(([what, at]) => `${what}: ${at.join(', ')}`));
  check('the first screens of maintenance task 82b at 390 x 844', [heads.length, said.length, asked.length, waits.length, oneText.length, [...heads.slice(0, 3), ...said, ...asked, ...waits, ...oneText].every((at) => at <= 844)], [4, 3, 2, 3, 3, true]);
  await answers(page, 'ordinary', SIZES, true);
  await moderates(page, 'ordinary', SIZES, true);
  await cases(page, 'ordinary', SIZES, true);
  await sets(page, 'ordinary', SIZES, true);
  await runs(page, 'ordinary', SIZES, true);
  await worlds(page, 'ordinary', SIZES);
  await things(page, 'ordinary', SIZES);
  await tongues(page, 'ordinary', SIZES);
  await notices(page, 'ordinary', SIZES);
  // The worst: an address of 2,000 letters, an entry with no space in it, names of 25 wide letters, numbers of seven figures.
  const answer = await (await page.request.post(base + 'crawl-set.php')).text();
  check('the worst rows', answer, 'ok');
  await look(page, 'worst', SIZES);
  await answers(page, 'worst', SIZES, false);
  await moderates(page, 'worst', SIZES, true);
  await cases(page, 'worst', SIZES, true);
  await sets(page, 'worst', SIZES, true);
  await runs(page, 'worst', SIZES, true);
  await worlds(page, 'worst', SIZES);
  await things(page, 'worst', SIZES);
  await tongues(page, 'worst', SIZES);
  await notices(page, 'worst', SIZES);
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
  await worlds(plain, 'no script', [[320, 640], [390, 844], [1280, 800]]);
  await things(plain, 'no script', [[320, 640], [390, 844], [1280, 800]]);
  await tongues(plain, 'no script', [[320, 640], [390, 844], [1280, 800]]);
  await notices(plain, 'no script', [[320, 640], [390, 844], [1280, 800]]);
  // The drinks for a player with the module's own "Has access to the drinks editor" and no staff flag: the same pages in the player's frame.
  check('the preference', await (await page.request.post(base + 'crawl-things.php?state=player')).text(), 'ok');
  await things(await open({}, PLAYER, '2'), 'ordinary', SIZES, 'player');
  await things(await open({}, PLAYER, '2'), 'worst', SIZES, 'player');
  await things(await open({ javaScriptEnabled: false }, PLAYER, '2'), 'no script', [[320, 640], [390, 844], [1280, 800]], 'player');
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
      await step('there the open Menu offers Back to the Game', back && (await back.isVisible()));
      if (back) {
        await Promise.all([page.waitForNavigation(), back.click()]);
        m = await page.evaluate(MEASURE);
        await step('a tap on Back to the Game reaches the village, the player frame', page.url().includes('village.php') && !m.staff && m.open === null);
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
