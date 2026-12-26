// Maintenance task 59: the bank and Dag in Chromium. Run by bank.py, which installs the game, makes the player and serves it
// (tap_targets.py's harness); CI has no browser, so this is a local check (CLAUDE.md, "No test may skip in CI").
// node bank.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const pictures = process.env.RZ_BANK_PICTURES;
const ROWAN = 4;
const LOGIN = ['CrawlRowan', 'Synthetic crawl player password'];
const SIZES = [[320, 640], [390, 844], [600, 900], [601, 900], [768, 1024], [900, 800], [901, 800], [1024, 768], [1152, 800], [1280, 650], [1440, 900], [844, 390]];
const steps = [];
const check = (step, found, wanted) => steps.push({ step, ok: JSON.stringify(found) === JSON.stringify(wanted), found });

(async () => {
  const browser = await chromium.launch();
  const messages = [];
  const visit = async (options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 650 }, ...options });
    const page = await context.newPage();
    page.on('console', (m) => { if ((m.type() === 'error' && !/status of 409/.test(m.text())) || /Content Security|Refused to/i.test(m.text())) messages.push(m.text()); });
    page.on('pageerror', (e) => messages.push(String(e)));
    return page;
  };
  const open = async (options = {}) => {
    const page = await visit(options);
    await page.goto(base + 'home.php');
    await page.fill('input[name=name]', LOGIN[0]);
    await page.fill('input[name=password]', LOGIN[1]);
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
    await page.context().setExtraHTTPHeaders({ 'X-Crawl-Acct': String(ROWAN) });
    return page;
  };
  const set = async (page, ...queries) => {
    const answer = await (await page.request.post(base + 'crawl-set.php', { data: queries })).text();
    if (answer !== 'ok') throw new Error(answer);
  };
  // The player as the drawings have them, and the other three; Dag's wanted as the drawing has them where a case says so.
  const calm = [
    ['UPDATE accounts SET gold=1457,goldinbank=3741,amountouttoday=0,transferredtoday=0 WHERE acctid=4', []], ['DELETE FROM bounty', []],
    ["DELETE FROM module_userprefs WHERE modulename='dag' AND userid=4", []],
  ];
  const account = (login) => `(SELECT acctid FROM accounts WHERE login='${login}')`;
  const wanted = (...list) => list.map(([login, amount]) => [`INSERT INTO bounty (amount,target,setter,setdate) SELECT ?,acctid,0,'2026-01-01 00:00:00' FROM accounts WHERE login=?`, [amount, login]]);
  const two = wanted(['Corwin', 1350], ['Maren', 600]);
  const picture = async (page, name) => {
    if (!pictures) return;
    await page.evaluate(() => { for (const img of document.querySelectorAll('img')) img.loading = 'eager'; });
    await page.waitForFunction(() => [...document.images].every((img) => img.complete));
    await page.screenshot({ path: `${pictures}/${name}.png` });
    await page.screenshot({ path: `${pictures}/${name}-whole.png`, fullPage: true });
  };

  // What is wrong with the page at this size: too wide, something cut, a word broken, a target too small, text too faint.
  const wrong = (page, width) => page.evaluate((width) => {
    const found = [];
    if (document.documentElement.scrollWidth > innerWidth) found.push('sideways ' + document.documentElement.scrollWidth);
    const shown = (e) => e.checkVisibility() && e.getBoundingClientRect().width > 1;
    const main = document.querySelector('.rz-main');
    for (const e of main.querySelectorAll('*')) {
      if (shown(e) && !e.closest('select, svg') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') found.push('cut ' + (e.className || e.tagName) + ' ' + e.textContent.trim().slice(0, 40));
    }
    if (width <= 600) for (const e of main.querySelectorAll('a, button, summary, input:not([type=hidden]), select')) {
      const rects = [...e.getClientRects()], w = Math.max(...rects.map((r) => r.width)), h = Math.max(...rects.map((r) => r.height));
      if (shown(e) && (w < 43.9 || h < 43.9)) found.push(`small ${(e.textContent || e.name || e.value).trim().slice(0, 30)} ${Math.round(w)}x${Math.round(h)}`);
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
    }
    const texts = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
    while (texts.nextNode()) for (const word of texts.currentNode.data.matchAll(/[^\s-]+/g)) {
      if (!shown(texts.currentNode.parentElement)) continue;
      const range = document.createRange();
      range.setStart(texts.currentNode, word.index);
      range.setEnd(texts.currentNode, word.index + word[0].length);
      if (new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size > 1) found.push('broken ' + word[0]);
    }
    return [...new Set(found)];
  }, width);

  const rowan = await open();
  const go = (address) => (page) => page.goto(base + address);
  const press = (selector) => async (page) => Promise.all([page.waitForNavigation(), page.locator(selector).first().click()]);
  const then = (...reach) => async (page) => { for (const step of reach) await step(page); };
  const fill = (selector, value) => async (page) => page.fill(selector, value);
  const depositing = (amount) => then(go('bank.php'), fill('#bank-amount', amount), press('.rz-bankform button >> text=Deposit'));
  const sending = (to, amount) => then(go('bank.php'), press('.rz-also-two a >> text=Send Gold'), fill('#bank-to', to), fill('#bank-much', amount), press('.rz-paperform button'));
  const bounty = (who, amount) => then(go('runmodule.php?module=dag'), fill('#dag-contractname', who), fill('#dag-amount', amount), press('.rz-bounty button'));
  const cases = {
    'bank': [go('bank.php')],
    'bank-debt': [go('bank.php'), [['UPDATE accounts SET gold=30,goldinbank=-1100 WHERE acctid=4', []]]],
    'bank-deposited': [depositing('500')],
    'bank-short': [depositing('5000')],
    'send': [then(go('bank.php'), press('.rz-also-two a >> text=Send Gold'))],
    'send-short': [sending('co', '9999')],
    'who-one': [sending('corw', '100')],
    'who-several': [sending('co', '100')],
    'loan': [then(go('bank.php'), press('.rz-also-two a >> text=Take Out a Loan'))],
    'dag-nobody': [go('runmodule.php?module=dag')],
    'dag-one': [go('runmodule.php?module=dag'), wanted(['Corwin', 1350])],
    'dag-several': [go('runmodule.php?module=dag'), two],
    'dag-question': [bounty('co', '500'), two],
    'dag-answer': [bounty('Corwin', '450'), two],
  };
  for (const [name, [reach, queries = []]] of Object.entries(cases)) {
    await set(rowan, ...calm, ...queries);
    await rowan.setViewportSize({ width: 1280, height: 650 });
    await reach(rowan);
    const found = [];
    for (const [width, height] of SIZES) {
      await rowan.setViewportSize({ width, height });
      found.push(...(await wrong(rowan, width)).map((what) => `${width}: ${what}`));
      await picture(rowan, `${name}-${width}`);
    }
    await rowan.setViewportSize({ width: 1280, height: 650 });
    check(`${name}: nothing sideways, cut, broken, small or faint at twelve sizes`, found, []);
  }

  // The first screens: what must be whole over the tabs (390 x 844) and in the window (1280 x 650).
  const box = async (page, selector, nth = 0) => { const r = await page.locator(selector).nth(nth).boundingBox(); return r && [Math.round(r.y), Math.round(r.y + r.height)]; };
  const screens = [
    ['bank', go('bank.php'), {
      390: ['.rz-facts', '.rz-bank-all button', '.rz-bankform button >> nth=0', '.rz-bankform button >> nth=1', '.rz-also-two li >> nth=0', '.rz-also-two li >> nth=1'],
      1280: ['.rz-facts', '.rz-bank-all button', '.rz-bankform button >> nth=1', '.rz-also-two li >> nth=1'] }, '.rz-bank-all button'],
    ['bank-deposited', depositing('500'), { 390: ['.rz-answer', '.rz-facts', '.rz-bank-all button', '.rz-bankform button >> nth=1'], 1280: [] }, '.rz-bank-all button'],
    ['send', then(go('bank.php'), press('.rz-also-two a >> text=Send Gold')), { 390: ['.rz-paperform button'], 1280: ['#bank-to', '#bank-much'] }, '.rz-paperform button'],
    ['who-several', sending('co', '100'), { 390: ['.rz-who >> nth=0', '.rz-who >> nth=1'], 1280: ['.rz-who >> nth=1'] }, '.rz-who button'],
    ['loan', then(go('bank.php'), press('.rz-also-two a >> text=Take Out a Loan')), { 390: ['.rz-paperform button'], 1280: ['.rz-paperform button'] }, '.rz-paperform button'],
    ['dag-several', go('runmodule.php?module=dag'), { 390: ['.rz-lead', '.rz-who >> nth=0', '.rz-who >> nth=1', '#dag-contractname'], 1280: ['.rz-who >> nth=1', '#dag-contractname', '.rz-bounty button'] }, '.rz-who a'],
  ];
  for (const [name, reach, must, first] of screens) {
    for (const [width, height] of [[390, 844], [1280, 650]]) {
      await set(rowan, ...calm, ...(name === 'dag-several' ? two : []));
      await rowan.setViewportSize({ width, height });
      await reach(rowan);
      const edge = width === 390 ? await rowan.$eval('.rz-tabbar', (e) => Math.round(e.getBoundingClientRect().top)) : height;
      const rects = [];
      for (const selector of must[width]) rects.push(await box(rowan, selector));
      const over = must[width].filter((_, n) => !rects[n] || rects[n][1] > edge);
      check(`${name} at ${width} x ${height}: the first to press ${await box(rowan, first)}, then ${must[width].map((s, n) => `${s} ${rects[n]}`).join('; ')} (over ${edge})`, over, []);
      if (pictures) await rowan.screenshot({ path: `${pictures}/first-${name}-${width}.png` });
    }
  }

  // Without scripts: the same pages, and the presses go through.
  const bare = await open({ javaScriptEnabled: false });
  for (const width of [390, 1280]) {
    await bare.setViewportSize({ width, height: 844 });
    await set(rowan, ...calm, ...two);
    await bare.goto(base + 'bank.php');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-bank-${width}.png`, fullPage: true });
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-bank-all button')]);
    check(`bank at ${width}, no scripts: the gold button`, await bare.locator('.rz-answer h2').textContent(), '1,457 Gold Is in the Bank');
    await bare.fill('#bank-amount', '57');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-bankform button >> text=Withdraw')]);
    check(`bank at ${width}, no scripts: Withdraw`, await bare.locator('.rz-answer h2').textContent(), '57 Gold Is on You');
    await bare.fill('#bank-amount', '7');
    await Promise.all([bare.waitForNavigation(), bare.press('#bank-amount', 'Enter')]);
    check(`bank at ${width}, no scripts: Enter deposits`, await bare.locator('.rz-answer h2').textContent(), '7 Gold Is in the Bank');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-also-two a >> text=Send Gold')]);
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-send-${width}.png`, fullPage: true });
    await bare.fill('#bank-to', 'corw');
    await bare.fill('#bank-much', '20');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-paperform button')]);
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-who button')]);
    check(`send at ${width}, no scripts: it goes`, await bare.locator('.rz-answer h2').textContent(), '20 Gold Sent to Yeoman Corwin');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-also-two a >> text=Take Out a Loan')]);
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-loan-${width}.png`, fullPage: true });
    await Promise.all([bare.waitForNavigation({ timeout: 2000 }).catch(() => {}), bare.click('.rz-paperform button')]);
    check(`loan at ${width}, no scripts: an empty box is not sent`, await bare.locator('.rz-paperform').count(), 1);
    await set(rowan, ['UPDATE accounts SET gold=1457,goldinbank=0,amountouttoday=0 WHERE acctid=4', []]);
    await bare.goto(base + 'bank.php');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-also-two a >> text=Take Out a Loan')]);
    await bare.fill('#bank-loan', '50');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-paperform button')]);
    check(`loan at ${width}, no scripts: it is lent`, await bare.locator('.rz-answer h2').textContent(), '50 Gold Borrowed');
    await set(rowan, ...calm, ...two);
    await bare.goto(base + 'runmodule.php?module=dag');
    if (pictures) await bare.screenshot({ path: `${pictures}/no-scripts-dag-${width}.png`, fullPage: true });
    await bare.fill('#dag-contractname', 'corw');
    await bare.fill('#dag-amount', '450');
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-bounty button')]);
    await Promise.all([bare.waitForNavigation(), bare.click('.rz-who button')]);
    check(`dag at ${width}, no scripts: a bounty`, await bare.locator('.rz-answer h2').textContent(), 'A Bounty on Yeoman Corwin');
  }
  check('no message in the console, the Content Security Policy\'s among them', messages, []);
  fs.writeFileSync(out, JSON.stringify(steps));
  await browser.close();
})().catch((error) => { console.error(error); process.exit(1); });
