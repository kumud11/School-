// Drive the real AI lesson-plan button and capture the failure.
export default async function run(page, ui) {
  const base = 'http://localhost/LAN';

  // 1) Log in as teacher
  await page.goto(base + '/login.php', { waitUntil: 'domcontentloaded' });
  await page.fill('#email', 'teacher@school.local');
  await page.fill('#password', 'teacher123');
  await page.check('#roleTeacher');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => { }),
    page.click('button[type="submit"]')
  ]);
  const afterLogin = page.url();

  // 2) Go to the whiteboard sessions page (lesson-plan form / AI buttons)
  await page.goto(base + '/whiteboard/sessions.php?tab=plans', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(800);

  // 3) Fill the lesson-plan form fields the button reads
  await page.fill('#planTitle', 'Photosynthesis').catch(() => { });
  await page.fill('#planSubject', 'Science').catch(() => { });
  // pick a class if the select has options
  try {
    const opt = await page.locator('#planClass option').nth(1).getAttribute('value');
    if (opt) await page.selectOption('#planClass', opt);
  } catch (e) { }

  // 4) Capture the fetch call + its response
  const calls = [];
  page.on('response', async (res) => {
    if (/ai\.php/i.test(res.url())) {
      let body = '';
      try { body = (await res.text()).slice(0, 600); } catch (e) { }
      calls.push({ url: res.url(), status: res.status(), body });
    }
  });
  page.on('requestfailed', (req) => {
    if (/ai\.php/i.test(req.url())) calls.push({ url: req.url(), failed: req.failure()?.errorText });
  });

  // 5) Click "AI Generate Plan (Python API)"
  const snap = await ui.snapshot();
  const apiBtn = snap.match(/@(e\d+) button "AI Generate Plan \(Python API\)"/)?.[1]
    || snap.match(/@(e\d+) button[^\n]*Python API/)?.[1];
  if (!apiBtn) return { error: 'AI API button not found', snapshot: snap, afterLogin };

  // Auto-dismiss any alert() the handler raises
  let alertText = null;
  page.on('dialog', async (d) => { alertText = d.message(); await d.dismiss(); });

  await ui.click(apiBtn);
  await page.waitForTimeout(4000);

  return {
    afterLogin,
    clickedButton: 'AI Generate Plan (Python API)',
    alertText,
    networkCalls: calls,
    url: page.url()
  };
}
