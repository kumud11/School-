// Temporary QA script: log in as admin, open the content scraper, select the ICSE
// board, and run a real import, then report what rendered.
export default async function run(page, ui) {
  await page.goto('http://localhost/LAN/login.php', { waitUntil: 'domcontentloaded' });

  // Find the login form's email + password fields
  const email = page.locator('input[name=email], input[type=email]').first();
  const pass = page.locator('input[name=password], input[type=password]').first();
  await email.fill('admin@school.local');
  await pass.fill('admin123');
  // Role tiles: "Admin" must be selected or the form's constraint validation blocks submit
  const adminTile = page.locator('input[name=role][value=admin]').first();
  if (await adminTile.count()) await adminTile.check({ force: true });
  await Promise.all([
    page.waitForLoadState('domcontentloaded'),
    page.locator('form button[type=submit], form input[type=submit]').first().click(),
  ]);
  const loggedIn = page.url();
  if (!/admin|dashboard/i.test(loggedIn)) return { error: 'login failed', url: loggedIn, body: (await page.textContent('body')).slice(0, 300) };

  await page.goto('http://localhost/LAN/admin/index.php?page=content_scraper', { waitUntil: 'domcontentloaded' });

  // Board dropdown: confirm ICSE options are present
  const boardOptions = await page.$$eval('select[name=board_code] option', els => els.map(e => e.value + ' :: ' + e.textContent.trim()));

  // Select the ICSE board — the form auto-submits on change
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    page.selectOption('select[name=board_code]', 'icse'),
  ]);
  await page.waitForSelector('select[name=icse_publisher]', { timeout: 20000 });

  const publisherOptions = await page.$$eval('select[name=icse_publisher] option', els => els.map(e => e.value + ' :: ' + e.textContent.trim()));
  const hasMedium = await page.locator('select[name=board_medium]').count();

  // Fill in the ICSE import: publisher = Selina, class 10, save to library
  await page.selectOption('select[name=icse_publisher]', 'selina');
  await page.selectOption('select[name=board_class]', '10');
  await page.selectOption('select[name=board_limit]', '20');
  const saveBox = page.locator('#boardSave');
  if (await saveBox.count() && !(await saveBox.isChecked())) await saveBox.check();

  await page.waitForTimeout(200);
  const before = await page.textContent('body');

  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 120000 }),
    page.locator('button:has-text("Import Textbooks")').click(),
  ]);
  await page.waitForTimeout(500);

  const body = await page.textContent('body');
  const resultsRows = await page.$$eval('table tbody tr', trs => trs.length);
  const alertText = await page.$$eval('.alert', els => els.map(e => e.innerText.trim().slice(0, 200)));
  const sampleTitles = await page.$$eval('table tbody tr td:first-child strong', els => els.slice(0, 5).map(e => e.innerText.trim()));
  const icseBadges = await page.$$eval('table tbody tr .badge', els => els.map(e => e.innerText.trim()).filter(t => t.startsWith('icse_')));

  return {
    loggedInUrl: loggedIn,
    boardOptions,
    publisherOptions,
    mediumSelectShownForIcse: hasMedium,
    resultRowCount: resultsRows,
    alerts: alertText,
    sampleTitles,
    icseSourceBadges: [...new Set(icseBadges)].slice(0, 8),
    pageHasIcseText: /Selina|ICSE/.test(body),
  };
}
