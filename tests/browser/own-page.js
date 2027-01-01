// Maintenance task 94: a player's own page by their portrait and name, and the way back in gold, in Chromium. Run by
// own_page.py, which installs the game, makes the players and serves it (tap_targets.py's harness); CI has no browser, so
// this is a local check (CLAUDE.md, "No test may skip in CI").  node own-page.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_OWN_PAGE_PICTURES;
const PASSWORD = 'Synthetic crawl player password';
const WIDTHS = [[320, 640], [390, 844], [800, 900], [1366, 800]];
const NAME = 'Yeoman Rowanberry';
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const open = async (login, id, password, size) => {
    const context = await browser.newContext({ viewport: { width: size[0], height: size[1] }, hasTouch: size[0] <= 600, isMobile: size[0] <= 600 });
    const page = await context.newPage();
    page.on('console', (m) => { if (m.type() === 'error' || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', login);
    await page.fill('input[name=password]', password);
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    page.rz = id;
    return page;
  };
  // An address as if reached by its link; what is pressed on the page after goes by the game's own navigation.
  const visit = async (page, address) => {
    await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': String(page.rz) });
    await page.goto(base + address);
    await page.context().setExtraHTTPHeaders({});
  };
  const press = async (page, locator) => Promise.all([page.waitForNavigation(), locator.click()]);
  const here = (page) => page.url().slice(base.length).replace(/[?&]c=[0-9-]+$/, '');
  const picture = async (page, name) => {
    if (pictures) await page.screenshot({ path: `${pictures}/${name}.png` });
  };
  const fits = (page) => page.evaluate(() => {
    const title = document.querySelector('h1.rz-title');
    return [document.documentElement.scrollWidth <= innerWidth, title.scrollWidth <= title.clientWidth + 1 && title.getBoundingClientRect().right <= innerWidth];
  });
  // The visible links to one's own page: where each stands, and its height.
  const links = (page) => page.evaluate(() => [...document.querySelectorAll('a.rz-me')].filter((a) => a.checkVisibility() && a.getBoundingClientRect().width > 1).map((a) => ({
    where: a.closest('.rz-phonehead') ? 'phone' : a.closest('.rz-strip') ? 'strip' : 'panel',
    portrait: a.classList.contains('rz-me-portrait'), height: Math.round(a.getBoundingClientRect().height), tab: a.tabIndex,
  })));
  const place = (width) => width <= 600 ? 'phone' : width < 1152 ? 'strip' : 'panel';
  const scope = { phone: '.rz-phonehead', strip: '.rz-strip', panel: '.rz-character' };
  const gold = (page) => page.evaluate(() => {
    const way = [...document.querySelectorAll('.rz-wayout')].find((e) => e.checkVisibility());
    const root = getComputedStyle(document.documentElement);
    const rgb = (name) => { const probe = document.createElement('i'); probe.style.color = root.getPropertyValue(name); document.body.appendChild(probe); const c = getComputedStyle(probe).color; probe.remove(); return c; };
    if (!way) return null;
    const style = getComputedStyle(way);
    return [style.backgroundColor === rgb('--accent'), style.color === rgb('--ground'), style.fontWeight, Math.round(way.getBoundingClientRect().height) >= 44];
  });

  for (const size of WIDTHS) {
    const [width] = size;
    const me = await open('CrawlPlayer', 2, PASSWORD, size);
    const dead = await open('CrawlDead', 3, PASSWORD, size);
    for (const [page, address, lands] of [[me, 'village.php', 'village.php'], [me, 'bank.php', 'village.php'], [me, 'inn.php', 'village.php'], [me, 'forest.php', 'village.php'],
      [me, 'runmodule.php?module=gallery&op=wall', 'runmodule.php?module=gallery'], [dead, 'shades.php', 'shades.php']]) {
      const label = `${width} ${address}`;
      await visit(page, address);
      check(`${label}: fits`, await fits(page), [true, true]);
      const found = await links(page);
      const first = found.filter((one) => one.where === place(width));
      check(`${label}: the ${place(width)}'s name and portrait`, first.map((one) => [one.portrait, one.tab]).sort(), [[false, 0], [true, -1]]);
      if (width <= 600) check(`${label}: 44px high`, found.filter((one) => one.height < 44), []);
      if (address === 'village.php' || address === 'bank.php') await picture(page, `${width}-${address.split('.')[0]}`);
      if (address === 'inn.php') await picture(page, `${width}-inn`);
      for (const which of ['a.rz-me:not(.rz-me-portrait)', 'a.rz-me-portrait']) {
        await visit(page, address);
        await press(page, page.locator(`${scope[place(width)]} ${which}`).first());
        check(`${label} ${which.includes('not') ? 'name' : 'portrait'}: their own page`, [here(page).split('&')[0], await page.locator('h1.rz-title').textContent(), (await links(page)).length], [`bio.php?char=${page.rz}`, NAME, 0]);
        if (address === 'village.php' && width !== 800) await picture(page, `${width}-own-page`);
        if (width <= 900) {
          check(`${label}: the way back is gold`, await gold(page), [true, true, '700', true]);
          await press(page, page.locator('.rz-main .rz-wayout').first());
        } else {
          await press(page, page.locator('.rz-nav a:has-text("Return whence you came"), .rz-main .rz-wayout:visible').first());
        }
        check(`${label}: and back`, here(page).startsWith(lands.split('?')[0]) && here(page).includes(lands.split('?')[1] || ''), true);
      }
    }
    // The name keeps its colors, and is underlined on hover and on focus.
    await visit(me, 'village.php');
    const name = me.locator(`${scope[place(width)]} a.rz-me:not(.rz-me-portrait)`).first();
    const look = () => name.evaluate((a) => { const s = getComputedStyle(a); return [s.textDecorationLine, s.color === getComputedStyle(a.parentElement).color]; });
    check(`${width} the name at rest`, await look(), ['none', true]);
    await name.hover();
    check(`${width} the name on hover`, await look(), ['underline', true]);
    await me.mouse.move(0, 0);
    await name.focus();
    await me.keyboard.press('Shift+Tab');
    await me.keyboard.press('Tab');
    check(`${width} the name on focus`, await look(), ['underline', true]);
    // The way back on a page that has one below 901, a paper and a staff page at every width; Mail too.
    const admin = await open('CrawlAdmin', 1, 'Synthetic crawl admin password', size);
    for (const [page, address, shot] of [[me, 'mail.php', 'mail'], [admin, 'user.php?op=edit&userid=2', 'staff']]) {
      await visit(page, address);
      check(`${width} ${address}: fits`, await fits(page), [true, true]);
      check(`${width} ${address}: the way back is gold`, await gold(page), [true, true, '700', true]);
      await picture(page, `${width}-${shot}`);
    }
    if (width > 900) {
      // Above the stack a page with a menu keeps its row, and no button beside the title.
      await visit(me, 'forest.php');
      check(`${width} forest.php: no button beside the title where there is a menu`, await me.locator('.rz-main-menu > .rz-wayout:visible').count(), 0);
    }
    for (const page of [me, dead, admin]) await page.context().close();
  }
  check('nothing in the console, the Content Security Policy among it', messages, []);
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(steps));
})();
