const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = process.argv[2];
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base), 'Use an isolated demo-enabled server');

(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const page = await browser.newPage();
    await page.goto(base + '/login');
    await page.locator('form[action="/demo"] button').click();
    await page.locator('.hero').waitFor();
    await page.goto(base + '/entry');
    const entry = page.locator('#entry');
    await entry.locator('[name="amount"]').fill('15');
    await entry.locator('[name="note"]').fill('Audit original');
    const original = await entry.evaluate(form => Object.fromEntries(new FormData(form)));
    await entry.getByRole('button', { name: 'Save transaction' }).click();
    await page.getByLabel('Edit Audit original').click();
    await entry.locator('[name="note"]').fill('Audit edited');
    await entry.getByRole('button', { name: 'Save changes' }).click();
    await page.getByText('Audit edited', { exact: true }).waitFor();

    await page.goto(base + '/entry');
    const income = await entry.locator('option[data-kind="income"]').first().getAttribute('value');
    await entry.locator('[name="category"]').selectOption(income);
    await entry.locator('[name="amount"]').fill('15');
    await entry.getByRole('button', { name: 'Save transaction' }).click();
    await page.waitForURL(base + '/transactions');
    await page.goto(base + '/entry');
    assert.equal(await entry.locator('[name="version"]').inputValue(), original.version);

    const response = await page.request.post(base + '/entry', {
      form: original,
      headers: { Referer: base + '/entry' },
      maxRedirects: 0,
    });
    assert.equal(new URL(response.headers().location, base).pathname, '/transactions');
    await page.goto(base + '/transactions');
    assert.equal(await page.getByText('Audit original', { exact: true }).count(), 0);
    assert.equal(await page.getByText('Audit edited', { exact: true }).count(), 1);
    console.log('PASS an edited transaction retains duplicate submission protection');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
