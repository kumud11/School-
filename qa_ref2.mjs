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

  const box = await page.locator('#whiteboardCanvas').boundingBox();

  // Sticky note: press 'n', then click canvas (prompt stubbed)
  await page.evaluate(() => { window.prompt = () => 'Remember homework due Friday'; });
  await page.keyboard.press('n');
  await page.waitForTimeout(200);
  await page.mouse.click(box.x + 200, box.y + 150);
  await page.waitForTimeout(800);
  out.stickyDrawn = await page.evaluate(() => {
    const c = document.getElementById('whiteboardCanvas');
    const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data;
    let yellow = 0;
    for (let i = 0; i < d.length; i += 40) { if (d[i] > 220 && d[i+1] > 220 && d[i+2] < 160) yellow++; }
    return yellow > 20;
  });

  // Laser: press 'k', draw a quick path, screenshot within the fade window
  await page.keyboard.press('k');
  await page.mouse.move(box.x + 300, box.y + 100);
  await page.mouse.down();
  for (let i = 0; i <= 25; i++) await page.mouse.move(box.x + 300 + i * 8, box.y + 100 + i * 6);
  await page.mouse.up();
  await page.screenshot({ path: 'laser_live.png' });
  await page.waitForTimeout(2000);
  await page.screenshot({ path: 'laser_faded.png' });

  // Opacity: set 35%, draw a black line, verify semi-transparent pixels on canvas
  await page.click('button.opacity-preset[onclick="setOpacity(\'1\', this)"]');
  await page.keyboard.press('p');
  await page.waitForTimeout(200);
  await page.mouse.move(box.x + 100, box.y + 500);
  await page.mouse.down();
  await page.mouse.move(box.x + 400, box.y + 500);
  await page.mouse.up();
  const opaque = await page.evaluate(() => {
    const c = document.getElementById('whiteboardCanvas');
    const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data;
    let dark = 0, semi = 0;
    for (let i = 0; i < d.length; i += 16) {
      if (d[i+3] > 0 && d[i+3] < 255) semi++;
      if (d[i] < 60 && d[i+1] < 60 && d[i+2] < 60) dark++;
    }
    return { dark, semi };
  });
  out.opaqueLine = opaque;
  await page.click('button.opacity-preset[onclick="setOpacity(\'0.35\', this)"]');
  await page.waitForTimeout(200);
  await page.mouse.move(box.x + 100, box.y + 560);
  await page.mouse.down();
  await page.mouse.move(box.x + 400, box.y + 560);
  await page.mouse.up();
  await page.waitForTimeout(200);
  const semi = await page.evaluate(() => {
    const c = document.getElementById('whiteboardCanvas');
    const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data;
    let semiDark = 0;
    for (let i = 0; i < d.length; i += 16) {
      if (d[i] < 160 && d[i+1] < 160 && d[i+2] < 160 && d[i+3] < 250) semiDark++;
    }
    return semiDark;
  });
  out.semiTransparentLinePixels = semi;

  return out;
}
