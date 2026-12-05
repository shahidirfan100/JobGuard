const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const path = require('node:path');

(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--disable-background-networking'] });
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1050 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => new URL(route.request().url()).origin === 'http://localhost:8080' ? route.continue() : route.abort());
    const base = 'http://localhost:8080';
    const login = async (username, password) => {
      await page.goto(base + '/wp-login.php');
      await page.locator('#user_login').fill(username);
      await page.locator('#user_pass').fill(password);
      await page.locator('#wp-submit').click();
      await page.waitForURL(url => url.pathname !== '/wp-login.php');
    };
    await login('fixture', 'fixture-only');
    for (const [index, slug, phrase] of [[1, 'adp-main-page', 'Draft checks run in the background'], [2, 'adp-settings-page', 'Draft queue'], [3, 'adp-log-page', 'Activity Log']]) {
      const response = await page.goto(base + '/wp-admin/admin.php?page=' + slug);
      assert.equal(response.status(), 200);
      const panel = page.locator('.djp-admin-page');
      await panel.waitFor();
      assert.ok((await panel.innerText()).includes(phrase));
      assert.ok(!(await panel.innerText()).includes('Immediate required-field guard'));
      await panel.screenshot({ path: path.join(process.env.JOBGUARD_SCREENS, 'screenshot-' + index + '.png'), animations: 'disabled' });
    }

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/wp-admin/admin.php?page=adp-settings-page');
    assert.ok(await page.locator('.djp-settings-panel').isVisible());
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'settings should not overflow at 390px');
    await page.context().clearCookies();
    await login('viewer', 'viewer-only');
    const denied = await page.goto(base + '/wp-admin/admin.php?page=adp-settings-page');
    assert.equal(denied.status(), 403);
    assert.equal(await page.locator('.djp-admin-page').count(), 0);
    assert.deepEqual(errors, []);
    console.log('All three admin pages rendered; mobile settings and subscriber access checks passed.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
