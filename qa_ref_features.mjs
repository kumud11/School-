export default async function run(page, ui) {
  const out = {};
  await page.goto('http://localhost/LAN/login.php');
  await page.waitForTimeout(800);
  await page.$$eval('input[name="role"]', els => { for (const e of els) { if (e.value.toLowerCase().includes('teach')) e.click(); } });
  await page.fill('input[name="email"]', 'teacher@school.local');
  await page.fill('input[name="password"]', 'teacher123');
  await page.click('button[type="submit"]');
  await page.waitForTimeout(2500);
  await page.goto('http://localhost/LAN/whiteboard/index.php');
  await page.waitForTimeout(1500);

  // new buttons exist
  out.laserBtn = await page.$$('button[onclick="setTool(\'laser\')"]').then(r => r.length);
  out.stickyBtn = await page.$$('button[onclick="setTool(\'sticky\')"]').then(r => r.length);
  out.opacityBtns = await page.$$('button.opacity-preset').then(r => r.length);
  out.shortcutBtn = await page.$$('button[onclick="showShortcuts()"]').then(r => r.length);

  // Test opacity: click 35%, draw check via globalAlpha in draw fn (simulate via state)
  await page.click('button.opacity-preset[onclick="setOpacity(\'0.35\', this)"]');
  await page.waitForTimeout(300);
  out.opacityLabel = await page.$eval('#opacityValue', el => el.textContent);
  out.opacityState = await page.evaluate(() => typeof currentOpacity !== 'undefined' ? currentOpacity : null);

  // Test shortcuts panel via '?' key
  await page.keyboard.press('?');
  await page.waitForTimeout(800);
  out.shortcutModalShown = await page.$eval('#wbShortcutsModal', el => el.classList.contains('show')).catch(() => false);
  out.shortcutRows = await page.$$eval('#wbShortcutsModal tbody tr', r => r.length).catch(() => 0);
  await page.keyboard.press('Escape');
  await page.waitForTimeout(500);

  // Test laser tool: select laser, draw a path on canvas, verify laserPoints populated & fade
  await page.keyboard.press('k');
  await page.waitForTimeout(300);
  out.laserToolActive = await page.$eval('#laserBtn', el => el.classList.contains('active'));
  const box = await page.locator('#whiteboardCanvas').boundingBox();
  await page.mouse.move(box.x + 100, box.y + 100);
  await page.mouse.down();
  for (let i = 0; i <= 20; i++) await page.mouse.move(box.x + 100 + i * 10, box.y + 100 + i * 4);
  await page.mouse.up();
  out.laserPointsCount = await page.evaluate(() => (typeof laserPoints !== 'undefined' ? laserPoints.length : -1));
  await page.waitForTimeout(1800);
  out.laserFaded = await page.evaluate(() => (typeof laserPoints !== 'undefined' ? laserPoints.length === 0 : false));

  // Test sticky note via 'n' key (prompt) — override prompt
  await page.evaluate(() => { window.prompt = () => 'Remember homework due Friday'; });
  await page.keyboard.press('n');
  await page.waitForTimeout(600);
  out.stickyDrawn = await page.evaluate(() => {
    const c = document.getElementById('whiteboardCanvas');
    const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data;
    let yellow = 0;
    for (let i = 0; i < d.length; i += 40) { if (d[i] > 220 && d[i + 1] > 220 && d[i + 2] < 160) yellow++; }
    return yellow > 20;
  });

  await page.screenshot({ path: 'ref_features.png' });
  return out;
}
