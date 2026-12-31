// Maintenance task 89b: Choose Your Race and the character panel in Chromium, where they are narrowest. Run by
// narrow_columns.py, which installs the game, makes the players and serves it (tap_targets.py's harness); CI has no
// browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node narrow-columns.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_NARROW_PICTURES;
const SIZES = [[320, 640], [390, 844], [601, 900], [690, 900], [901, 800], [975, 800], [1280, 800]];
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const open = async (login) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await context.newPage();
    page.on('console', (m) => { if (m.type() === 'error' || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', login);
    await page.fill('input[name=password]', 'Synthetic crawl player password');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    return page;
  };
  const picture = async (page, name) => {
    if (!pictures) return;
    await page.evaluate(() => { for (const img of document.querySelectorAll('img')) img.loading = 'eager'; });
    await page.waitForFunction(() => [...document.images].every((img) => img.complete));
    await page.screenshot({ path: `${pictures}/${name}.png`, fullPage: true });
  };
  // What is wrong inside `where`: the page too wide, something cut, a word broken (one of `breaks` letters or more has to).
  const wrong = (page, where, breaks = 99) => page.evaluate(([where, breaks]) => {
    const found = [], root = document.querySelector(where);
    if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
    const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
    for (const e of root.querySelectorAll('*')) {
      if (shown(e) && !e.closest('select, svg') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline' && getComputedStyle(e).textOverflow !== 'ellipsis') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
    }
    const texts = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    while (texts.nextNode()) for (const word of texts.currentNode.data.matchAll(/[^\s-]+/g)) {
      if (!shown(texts.currentNode.parentElement) || word[0].length >= breaks) continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, [where, breaks]);

  const raceless = await open('CrawlNew');
  check('a new player chooses a race', (await raceless.locator('h1').textContent()).trim(), 'Choose Your Race');
  const cards = await raceless.locator('.rz-choice').count();
  for (const [width, height] of SIZES) {
    await raceless.setViewportSize({ width, height });
    check(`Choose Your Race at ${width}: nothing sideways, cut or broken`, await wrong(raceless, '.rz-main'), []);
    const card = await raceless.locator('.rz-choice').first().evaluate((e) => [getComputedStyle(e).paddingLeft, Math.round(e.querySelector('.rz-choice-art').getBoundingClientRect().width)]);
    const narrow = (width > 600 && width <= 690) || (width > 900 && width <= 975);
    check(`Choose Your Race at ${width}: ${cards} cards, ${card[0]} at the sides, the portrait ${card[1]}px`, [cards, card], [4, narrow ? ['12px', 72] : width <= 600 ? ['14px', 76] : ['16px', 96]]);
    await picture(raceless, `race-${width}`);
  }

  const friend = await open('CrawlFriend');
  for (const [width, height] of SIZES) {
    await friend.setViewportSize({ width, height });
    const found = await friend.evaluate(() => {
      const row = [...document.querySelectorAll('.rz-character .rz-statrow')].find((e) => e.textContent.includes('Abcdefgh')), numbers = row.querySelector('.rz-numbers'), panel = document.querySelector('.rz-character').getBoundingClientRect();
      const lines = (e) => { const range = document.createRange(); range.selectNodeContents(e); return new Set([...range.getClientRects()].filter((r) => r.width > 0).map((r) => Math.round(r.top))).size; };
      const at = numbers.getBoundingClientRect(), name = document.createTreeWalker(row, NodeFilter.SHOW_TEXT);
      let words = null;
      while (name.nextNode()) if (name.currentNode.data.includes('Abcdefgh')) words = name.currentNode.parentElement;
      return { says: numbers.textContent.trim(), lines: lines(numbers), inside: at.left >= panel.left && at.right <= panel.right && at.right <= innerWidth, name: lines(words) };
    });
    // Between a phone's width and 900 the panel is as wide as the page, and the name may fit.
    check(`the companion at ${width}: ${found.says} on ${found.lines} line, whole inside the panel, the name on ${found.name}`, [found.says, found.lines, found.inside, found.name > 1 || (width > 600 && width <= 900)], ['172/180', 1, true, true]);
    check(`the character panel at ${width}: nothing sideways, cut or broken but the long name`, await wrong(friend, '.rz-character', 50), []);
    await picture(friend, `panel-${width}`);
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
