// Maintenance task 79: installing, upgrading and the game that is down, in Chromium. Run by setup_and_down.py, which makes the
// pages and serves them; CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
//   node setup-and-down.js pages BASE OUT      every kept page at every width
//   node setup-and-down.js install|upgrade BASE TREE on|off     the walk of a host, with scripts or without
//   node setup-and-down.js back BASE TREE      "Back Soon"
const { chromium } = require('playwright');
const fs = require('fs');
const [what, base, folder, scripts] = process.argv.slice(2);
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1280, 800], [1440, 900], [844, 390]];
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

// What is wrong with the page at this size: too wide, something cut, a word broken, a target too small, text too faint, a box
// with no label or help that isn't there, two gold buttons.
const wrong = (page, width, long) => page.evaluate(([width, long]) => {
  const found = [];
  if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
  const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
  const main = document.querySelector('.rz-main');
  for (const e of main.querySelectorAll('*')) {
    if (shown(e) && !e.closest('svg, input, textarea') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
  }
  const file = main.querySelector('textarea');
  if (file && shown(file) && file.scrollHeight > file.clientHeight + 1) found.push('the file scrolls ' + file.scrollHeight + ' ' + file.clientHeight);
  if (width <= 600) for (const e of document.querySelectorAll('.rz-main :is(a, button, summary, label:has(> input), input:not([type=hidden]):not(label > input)), .rz-more a')) {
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
    if (!long && !e.closest('pre, code, option')) for (const word of walk.currentNode.data.matchAll(/[^\s\-/]+/g)) {
      const range = document.createRange();
      range.setStart(walk.currentNode, word.index);
      range.setEnd(walk.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
  }
  for (const e of main.querySelectorAll('input:not([type=hidden]), textarea')) {
    if (!e.labels.length && !e.getAttribute('aria-label')) found.push('no label ' + e.name);
    for (const id of (e.getAttribute('aria-describedby') || '').split(' ').filter(Boolean)) if (!document.getElementById(id)) found.push('no help ' + id);
    if (e.getAttribute('aria-invalid') === 'true' && !document.getElementById(e.id + '-why')) found.push('no reason ' + e.name);
  }
  for (const e of main.querySelectorAll('.rz-refused a')) if (!document.querySelector(e.getAttribute('href'))) found.push('leads nowhere ' + e.textContent);
  const gold = [...main.querySelectorAll('.rz-button-primary')].filter(shown).length;
  if (gold > 1) found.push('gold ' + gold);
  if (document.querySelectorAll('.rz-setup-steps [aria-current=step]').length !== (document.querySelector('.rz-setup-steps') ? 1 : 0)) found.push('steps');
  return found;
}, [width, long]);

const listen = (page, messages) => {
  // A refusal answers with its own status, which the browser notes; nothing else may be said.
  page.on('console', (m) => { if ((m.type() === 'error' && !/status of (400|403|409|429|500|503)/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
  page.on('pageerror', (e) => messages.push(String(e)));
};

async function pages(browser) {
  const names = Object.keys(JSON.parse(fs.readFileSync(folder + '/names.json')));
  const long = (name) => /refused|elsewhere|undeleted|upgrade-long|stopped|^done$/.test(name);
  const sizes = {};
  for (const javaScriptEnabled of [true, false]) {
    // Four pages at a time, each its own context.
    const queue = [...names];
    await Promise.all([1, 2, 3, 4].map(async () => {
      for (let name = queue.shift(); name; name = queue.shift()) {
        const context = await browser.newContext({ javaScriptEnabled, deviceScaleFactor: 1 });
        const page = await context.newPage();
        const messages = [];
        listen(page, messages);
        // "Back Soon" would go on by itself: the walk looks at that.
        await page.route('**/' + name + '.page', async (route) => { const answer = await route.fetch(); await route.fulfill({ response: answer, body: (await answer.text()).replace('http-equiv="refresh"', 'name="refresh"') }); });
        await page.goto(base + name + '.page', { waitUntil: 'load' });
        const found = [];
        for (const [width, height] of javaScriptEnabled ? SIZES : [[320, 640], [390, 844], [1280, 800]]) {
          await page.setViewportSize({ width, height });
          for (const open of [false, true]) {
            if (open && !(await page.locator('.rz-main details:not([open])').count())) continue;
            if (open) for (const line of await page.locator('.rz-main details:not([open]) > summary').all()) await line.click();
            for (const one of await wrong(page, width, long(name))) found.push(`${width}${open ? ' open' : ''}: ${one}`);
            if (width === 390 || width === 1280 || (width === 768 || width === 1024) && !open) {
              const all = await page.evaluate(() => Math.ceil(document.documentElement.getBoundingClientRect().height));
              if (javaScriptEnabled && !open) (sizes[name] ??= {})[width] = all;
              await page.screenshot({ path: `${folder}/${name}-${width}${open ? '-open' : ''}${javaScriptEnabled ? '' : '-noscript'}.png`, fullPage: true });
            }
            if (open) await page.reload();
          }
        }
        check(`${name}, scripts ${javaScriptEnabled ? 'on' : 'off'}: every width`, found, []);
        check(`${name}, scripts ${javaScriptEnabled ? 'on' : 'off'}: the console`, messages, []);
        await context.close();
      }
    }));
  }
  for (const name of names) sizes[name].bytes = (await (await fetch(base + name + '.page')).arrayBuffer()).byteLength;
  fs.writeFileSync(folder + '/sizes.json', JSON.stringify(sizes, null, 1));
}

const said = (page) => page.locator('.rz-main').innerText();
const press = (page, name) => Promise.all([page.waitForNavigation({ timeout: 120000 }), page.getByRole('button', { name, exact: true }).click()]);

// The setup file, as the page gives it: by its button, or selected by hand with no script.
async function make(page, javaScriptEnabled) {
  const box = page.locator('#rz-setup-file');
  const lines = await box.inputValue();
  if (javaScriptEnabled) {
    await page.getByRole('button', { name: 'Copy Both Lines' }).click();
    await page.getByRole('button', { name: 'Copied' }).waitFor({ timeout: 3000 });
    check('Copy Both Lines copies both', await page.evaluate(() => navigator.clipboard.readText()) === lines, true);
  } else check('no copy button without a script', await page.getByRole('button', { name: 'Copy Both Lines' }).count(), 0);
  fs.writeFileSync(folder + '/resurrection-setup.php', lines);
  await page.getByLabel('Now paste the second line here').fill(lines.split('\n')[1]);
}

async function install(page, javaScriptEnabled) {
  const db = JSON.parse(process.env.RZ_DB);
  await page.goto(base + 'setup.php');
  check('the checks', [(await said(page)).includes('Nothing is changed yet.'), await page.title()], [true, 'Install the Game']);
  await press(page, 'Continue');
  await make(page, javaScriptEnabled);
  await press(page, 'Continue');
  // As it comes: the browser says nothing of its own, and the page names every box it can't do without.
  await press(page, 'Install');
  check('the form as it comes names each box', [await page.locator('.rz-refused').innerText(), await page.locator('.rz-why').allInnerTexts()],
    ['Nothing was installed. Look at: Name, User, Login, Password.', ["This can't be empty.", "This can't be empty.", 'Use 3 to 25 letters and digits, starting with a letter.', 'Too short. Use at least 12 characters. A short sentence works.']]);
  await page.getByLabel('Server').fill(db.DB_HOST);
  await page.locator('#rz-setup-db-name').fill('not-a-name');
  await page.getByLabel('User').fill(db.DB_USER);
  await page.locator('#rz-setup-db-pass').fill(db.DB_PASS);
  await page.getByLabel('Login').fill('Keeper');
  await page.locator('#rz-setup-admin-password').fill('A short sentence works');
  await page.getByLabel('The same again').fill('A short sentence');
  await press(page, 'Install');
  check('a refused form names each box', await page.locator('.rz-refused a').allInnerTexts(), ['Name,', 'The same again.']);
  await page.locator('.rz-refused a').first().click();
  check('its link leads to the box', [new URL(page.url()).hash, await page.locator('#rz-setup-db-name').evaluate((e) => { const r = e.getBoundingClientRect(); return r.top >= 0 && r.bottom <= innerHeight; })], ['#rz-setup-db-name', true]);
  check('what was typed is there, but no password', [await page.getByLabel('Login').inputValue(), await page.locator('#rz-setup-db-pass').inputValue(), await page.locator('#rz-setup-admin-password').inputValue()], ['Keeper', '', '']);
  await page.locator('#rz-setup-db-name').fill(db.DB_NAME);
  await page.locator('#rz-setup-db-pass').fill(db.DB_PASS);
  await page.locator('#rz-setup-admin-password').fill('A short sentence works');
  await page.getByLabel('The same again').fill('A short sentence works');
  if (javaScriptEnabled) {
    const sent = page.waitForNavigation({ timeout: 120000 });
    // Asked for in the page itself, which is gone as soon as the answer comes.
    const note = await page.evaluate(() => new Promise((done) => {
      const button = document.querySelector('.rz-paperform button[type=submit]'), busy = document.getElementById('rz-setup-busy');
      button.click();
      setTimeout(() => done([busy.checkVisibility(), busy.innerText, button.disabled]), 50);
    }));
    check('the note while it runs', note, [true, 'Installing. Keep this page open.', true]);
    await sent;
  } else await press(page, 'Install');
  check('done', [await page.title(), await page.getByRole('link', { name: 'Log in as Keeper' }).count()], ['The Game Is Installed', 1]);
  await page.getByLabel('A web address').check();
  await press(page, 'Save the Choice');
  check('the address, once', [await page.getByRole('heading', { name: 'Copy This Now' }).count(), await page.getByLabel('The address').inputValue().then((a) => a.startsWith(base + 'webcron.php?key='))], [1, true]);
  if (javaScriptEnabled) {
    const address = await page.getByLabel('The address').inputValue();
    await page.getByRole('button', { name: 'Copy It' }).first().click();
    await page.getByRole('button', { name: 'Copied' }).waitFor({ timeout: 3000 });
    check('Copy It copies it', await page.evaluate(() => navigator.clipboard.readText()) === address, true);
  }
  await page.getByRole('link', { name: 'Log In' }).click();
  await page.waitForLoadState();
  check('the game answers', await page.locator('input[name=password]').count(), 1);
}

async function upgrade(page, javaScriptEnabled) {
  await page.goto(base + 'setup.php');
  await press(page, 'Continue');
  check('what waits', (await page.locator('.rz-lead').innerText()), 'The new version changes 2 things in your database.');
  await make(page, javaScriptEnabled);
  await page.getByLabel('Administrator login').fill('Keeper');
  await page.getByLabel('Administrator password').fill('A short sentence works');
  await page.getByRole('button', { name: 'Upgrade', exact: true }).click();
  check('the button waits for the backup', await page.locator('#rz-setup-backup').evaluate((e) => e.validity.valueMissing), true);
  await page.getByLabel('I took a backup just now').check();
  await press(page, 'Upgrade');
  check('the first part', [await page.title(), await page.locator('.rz-lead').innerText(), await page.getByRole('progressbar').evaluate((e) => [e.value, e.max])], ['Upgrading', '1 of 2 done. Keep this page open.', [1, 2]]);
  await press(page, 'Continue');
  check('done', [await page.title(), await page.locator('.rz-lead').innerText()], ['The Upgrade Is Done', 'Your game is up to date. 2 of 2 done.']);
}

// A player's page while the database is behind, and the same page by itself once it isn't: the test's own clock runs fast.
async function back(page) {
  await page.goto(base + 'home.php');
  await page.fill('input[name=name]', 'Keeper');
  await page.fill('input[name=password]', 'A short sentence works');
  await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
  await page.locator('a[href^="gardens.php"]').first().click();
  await page.waitForLoadState();
  const here = page.url(), title = await page.title();
  // The upgrade steps' folder gets one more step, and loses it again: the game is behind, then it isn't.
  const step = folder + '/upgrades/9999-setup-fixture-back.php';
  fs.writeFileSync(step, "<?php\nreturn ['description' => 'Back', 'apply' => static function (): void {}];\n");
  await page.goto(here);
  check('behind', [await page.title(), page.url() === here], ['Back Soon', true]);
  fs.unlinkSync(step);
  await page.waitForNavigation({ timeout: 45000 });
  // Its own address, or, as after any second look at a page, the page they left.
  check('back where the player was, by itself', [await page.title(), [here, base + 'badnav.php'].includes(page.url())], [title, true]);
}

(async () => {
  const browser = await chromium.launch();
  if (what === 'pages') await pages(browser);
  else {
    const javaScriptEnabled = scripts !== 'off';
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, javaScriptEnabled, permissions: ['clipboard-read', 'clipboard-write'] });
    const page = await context.newPage();
    const messages = [];
    listen(page, messages);
    await { install, upgrade, back }[what](page, javaScriptEnabled);
    check(`${what}: the console`, messages, []);
    for (const step of steps) step.step = `${what}, scripts ${javaScriptEnabled ? 'on' : 'off'}: ${step.step}`;
  }
  await browser.close();
  console.log(JSON.stringify(steps));
})().catch((error) => { console.error(error); process.exit(1); });
