const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const path = require('node:path');
const { startBrowserQA } = require('./browser-qa.cjs');

(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--disable-background-networking'] });
  let qa;
  let failed = true;
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1050 } });
    const base = 'http://localhost:8080';
    qa = await startBrowserQA(page, base, path.join(process.env.JOBGUARD_SCREENS, 'browser-qa'));
    const login = async (username, password) => {
      await page.goto(base + '/wp-login.php?redirect_to=' + encodeURIComponent(base + '/wp-admin/admin.php?page=adp-main-page'));
      await page.locator('#user_login').fill(username);
      await page.locator('#user_pass').fill(password);
      await page.locator('#wp-submit').click();
      await page.waitForURL(url => !url.pathname.includes('wp-login.php'));
      await page.waitForLoadState('networkidle');
      assert.ok((await page.context().cookies(base)).some(cookie => cookie.name.startsWith('wordpress_logged_in_')), 'fixture login cookie missing');
    };
    await login('fixture', 'fixture-only');
    console.log('Fixture admin URL:', page.url());
    for (const [index, slug, phrase] of [[1, 'adp-main-page', 'Draft checks run in the background'], [2, 'adp-settings-page', 'Protection Settings'], [3, 'adp-log-page', 'Activity Log']]) {
      const response = await page.goto(base + '/wp-admin/admin.php?page=' + slug);
      assert.equal(response.status(), 200);
      const panel = page.locator('.djp-admin-page');
      console.log('Opening', slug, 'landed at', page.url(), await page.title());
      if (!(await panel.count()) && page.url() !== base + '/wp-admin/admin.php?page=' + slug) {
        const retried = await page.goto(base + '/wp-admin/admin.php?page=' + slug);
        assert.equal(retried.status(), 200);
      }
      assert.ok(await panel.count(), 'Missing plugin panel: ' + page.url() + ' ' + (await page.title()));
      await panel.waitFor({ timeout: 5000 });
      assert.equal(await panel.locator('h1').evaluate(el => getComputedStyle(el).color), 'rgb(23, 19, 57)');
      assert.equal(await panel.locator('.djp-brand-mark').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(73, 57, 191)');
      assert.equal(await panel.locator('nav [aria-current="page"]').count(), 1);
      assert.ok(await panel.locator('.djp-brand-mark img').evaluate(img => img.complete && img.naturalWidth > 0));
      if (index === 1) {
        const link = panel.getByRole('link', { name: 'Settings' });
        await link.focus();
        await page.keyboard.press('Tab');
        assert.ok(await panel.getByRole('link', { name: 'Activity Log' }).evaluate(el => el.matches(':focus-visible') && getComputedStyle(el).outlineStyle === 'solid'));
        await panel.locator('h1').click();
      }
      assert.ok((await panel.innerText()).includes(phrase));
      assert.ok(!(await panel.innerText()).includes('Immediate required-field guard'));
      await page.waitForLoadState('networkidle');
      await panel.screenshot({ path: path.join(process.env.JOBGUARD_SCREENS, 'screenshot-' + index + '.png'), animations: 'disabled' });
    }

    for (const width of [1440, 1024, 768, 390, 320]) {
      await page.setViewportSize({ width, height: 844 });
      for (const slug of ['adp-main-page', 'adp-settings-page', 'adp-log-page']) {
        await page.goto(base + '/wp-admin/admin.php?page=' + slug);
        assert.ok(await page.locator('.djp-admin-page h1').isVisible());
        await qa.inspect('.djp-admin-page', slug + '-' + width);
      }
    }
    await page.goto(base + '/wp-admin/admin.php?page=adp-settings-page');
    const batch = page.getByLabel('Scan Batch Size', { exact: true });
    await batch.fill('13');
    await page.getByRole('button', { name: 'Save Changes' }).click();
    assert.equal(await batch.inputValue(), '13');
    await page.waitForLoadState('networkidle');
    await page.reload();
    await page.waitForLoadState('networkidle');
    assert.equal(await batch.inputValue(), '13', 'Saved setting was not persisted');
    await page.goto(base + '/');
    await page.waitForLoadState('networkidle');
    assert.equal(await page.locator('.djp-admin-page').count(), 0);
    assert.equal(await page.locator('link[href*="/job-duplicate-check/assets/css/admin.css"]').count(), 0);
    // Check intentionally denied navigation using a separate context; 403 is the expected result.
    const viewer = await browser.newPage();
    await viewer.route('**/*', route => new URL(route.request().url()).origin === base ? route.continue() : route.abort());
    await viewer.goto(base + '/wp-login.php');
    await viewer.locator('#user_login').fill('viewer');
    await viewer.locator('#user_pass').fill('viewer-only');
    await viewer.locator('#wp-submit').click();
    const denied = await viewer.request.get(base + '/wp-admin/admin.php?page=adp-settings-page');
    assert.equal(denied.status(), 403);
    await viewer.close();
    failed = false;
    console.log('All three admin pages rendered; mobile settings and subscriber access checks passed.');
  } catch (error) {
    console.error('Browser workflow failed:', error);
    throw error;
  } finally {
    try { if (qa) await qa.finish(failed); } finally { await browser.close(); }
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
