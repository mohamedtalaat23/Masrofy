// A restored draft may only be submitted with the record and version it came from.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const {before, after, test} = require('node:test');

const baseURL = process.argv[2];
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(baseURL));
let browser;
before(async () => { browser = await chromium.launch({channel:'chrome'}); });
after(async () => { await browser?.close(); });

async function demo(t) {
  const context = await browser.newContext({baseURL, reducedMotion:'reduce'});
  const errors = [];
  context.on('weberror', event => errors.push(event.error().message));
  t.after(async () => {
    await context.close();
    assert.deepEqual(errors, []);
  });
  const page = await context.newPage();
  await page.goto('/login');
  await page.click('form[action="/demo"] button');
  await page.waitForURL(baseURL+'/');
  return [page, await context.newPage()];
}

test('Back never applies an old amount to a new edit version', async t => {
  const [page, other] = await demo(t);
  await page.goto('/transactions');
  await page.getByLabel('Edit Campus lunch').click();
  await other.goto(page.url());
  await page.fill('#amount','110');
  await page.click('nav a[href="/goals"]');

  await other.fill('#amount','120');
  await other.click('#entry .primary');
  await other.waitForURL(baseURL+'/transactions');
  await page.goBack();
  await page.waitForSelector('#entry');
  assert.equal(await page.inputValue('#amount'),'120.00');
  assert.equal(await page.inputValue('#note'),'Campus lunch');
});

test('Back after saving cannot pair a submitted amount with a fresh key', async t => {
  const [page] = await demo(t);
  await page.goto('/entry');
  await page.fill('#amount','17.60');
  await page.fill('#note','Paid once');
  await page.click('#entry .primary');
  await page.waitForSelector('.item[data-note="Paid once"]');
  await page.goBack();
  await page.waitForSelector('#entry');
  assert.equal(await page.inputValue('#amount'),'');
  assert.equal(await page.inputValue('#note'),'');

  await page.goto('/goals');
  const form = page.locator('.contribution').first();
  await form.locator('[name=amount]').fill('11.11');
  await form.locator('button').click();
  await page.waitForSelector('.alert-success');
  await page.goBack();
  await form.waitFor();
  assert.equal(await form.locator('[name=amount]').inputValue(),'');
  assert.equal(await page.locator('.contribution-preview').first().innerText(),'');
});

test('Back cannot move a contribution from a deleted goal to another goal', async t => {
  const [page, other] = await demo(t);
  await page.goto('/goals');
  const firstGoal = page.locator('.goalpanel').first();
  await firstGoal.locator('input[name=amount]').first().fill('110');
  await other.goto(await firstGoal.locator('.manage-link').getAttribute('href'));
  await page.click('nav a[href="/transactions"]');
  await other.check('#confirm');
  await other.click('form[action="/delete-goal"] button');
  await other.waitForURL(baseURL+'/goals');

  await page.goBack();
  await page.waitForSelector('.goalpanel');
  assert.match(await firstGoal.innerText(), /Summer trip/);
  assert.equal(await firstGoal.locator('.contribution [name=amount]').inputValue(),'');
});

test('a removed reserve is never silently replaced when retrying an expense', async t => {
  const [page, other] = await demo(t);
  await other.goto('/plan');
  await other.click('#add-slot');
  await other.fill('.extra-slot input[maxlength]', 'Books');
  await other.fill('.extra-slot input[type=number]', '50');
  await other.click('#monthly-plan .primary');
  await other.waitForURL(baseURL+'/');

  await page.goto('/entry');
  await page.fill('#amount','33');
  await page.fill('#note','Study bag');
  await page.check('#use-reserve');
  await page.selectOption('#reserve-key',{index:1});
  await other.goto('/plan');
  await other.click('[data-remove-slot]');
  await other.click('#monthly-plan .primary');
  await other.waitForURL(baseURL+'/');

  await page.click('#entry .primary');
  await page.waitForSelector('.alert-danger');
  assert.equal(await page.isChecked('#use-reserve'),false);
  assert.match(await page.innerText('.alert-danger'), /reserve/i);
  assert.equal(await page.inputValue('#note'),'Study bag');
  assert.equal(await page.inputValue('#amount'),'33');
  await page.click('#entry .primary');
  await page.waitForURL(baseURL+'/transactions');
  assert.equal(await page.locator('[data-note="Study bag"]').count(),1);
  await other.goto('/');
  assert.equal(await other.getAttribute('#calculator','data-free'),'116700');
});

test('a rejected expense still prompts before a language reload discards the draft', async t => {
  const [page, other] = await demo(t);
  await page.goto('/entry');
  await page.fill('#amount','33');
  await page.fill('#note','Study bag');
  await other.goto('/entry');
  await other.fill('#amount','1');
  await other.click('#entry .primary');
  await other.waitForURL(baseURL+'/transactions');

  await page.click('#entry .primary');
  await page.waitForSelector('.alert-danger');
  let prompt;
  page.once('dialog', async dialog => { prompt = dialog.message(); await dialog.dismiss(); });
  await page.click('.language');
  assert.match(prompt, /discard your unsaved changes/);
  assert.equal(await page.inputValue('#note'),'Study bag');
  page.once('dialog', dialog => dialog.accept());
  await page.click('.language');
  await page.waitForSelector('html[lang=ar]');
  assert.equal(await page.inputValue('#note'),'');
});

test('a rejected schedule cannot change from an expense to income without a choice', async t => {
  const [page, other] = await demo(t);
  await other.goto('/categories');
  await other.fill('#name','Lab fee');
  await other.selectOption('#kind','expense');
  await other.click('form[action="/tools/create-category"] button');
  await page.goto('/recurring');
  await page.fill('#amount','100');
  await page.selectOption('#category',{label:'Expense · Lab fee'});
  await page.fill('#starts','9998-01-01');
  await other.click('form[action="/tools/retire"] button');

  await page.click('form[action="/tools/schedule"] button');
  await page.waitForSelector('.alert-danger');
  assert.equal(await page.inputValue('#amount'),'100');
  assert.equal(await page.inputValue('#category'),'');
  assert.equal(await page.locator('#category').evaluate(field => field.validity.valueMissing),true);
  await page.fill('#starts','2026-12-22');
  await page.selectOption('#category',{label:'Expense · Books'});
  await page.click('form[action="/tools/schedule"] button');
  await page.waitForSelector('.alert-success');
  const rows = page.locator('.tool-row').filter({hasText:'Books'});
  assert.equal(await rows.count(),2);
  for (const row of await rows.all()) assert.match(await row.innerText(),/−100 EGP/);
});

async function submitEntry(page) {
  const target = page.url();
  const [response] = await Promise.all([
    page.waitForResponse(r => r.request().method()==='POST' && r.url()===target),
    page.click('#entry .primary'),
  ]);
  return response;
}

test('a deleted transaction leaves a safe way back without disclosing its contents', async t => {
  const [page, other] = await demo(t);
  await page.goto('/transactions');
  await page.getByLabel('Edit Campus lunch').click();
  await other.goto(page.url());
  other.once('dialog', dialog => dialog.accept());
  await other.click('.remove button');
  await other.waitForURL(baseURL+'/transactions');
  const response = await submitEntry(page);
  assert.equal(response.status(),404);
  assert.match(await page.innerText('body'),/This record is unavailable/);
  assert.doesNotMatch(await page.innerText('body'),/Campus lunch/);
  await page.click('main a.primary');
  await page.waitForURL(baseURL+'/');
  await page.goto('/transactions');
  assert.equal(await page.locator('[data-note="Campus lunch"]').count(),0);
});

test('a changed shortfall after confirmation is fully translated in Arabic', async t => {
  const [page, other] = await demo(t);
  await page.click('.language');
  await page.waitForSelector('html[lang=ar]');
  await page.goto('/entry');
  await page.fill('#amount','1300');
  await page.click('#entry .primary');
  await page.check('#shortfall');
  await other.goto('/entry');
  await other.fill('#amount','20');
  await other.click('#entry .primary');
  await other.waitForURL(baseURL+'/transactions');
  await page.click('#entry .primary');
  await page.waitForLoadState('domcontentloaded');
  const warning = await page.innerText('.alert-danger');
  assert.match(warning,/خطتك أو رصيدك اتغيّر/);
  assert.match(warning,/ناقصك 120 جنيه/);
  assert.doesNotMatch(warning,/[A-Za-z]/);
  assert.equal(await page.locator('#shortfall').count(),0);
  assert.equal(await page.inputValue('#amount'),'1300');
});

test('Back after sign-out cannot show a cached ledger', async t => {
  const [page] = await demo(t);
  const ledger = await page.goto('/transactions');
  await page.getByLabel('Edit Campus lunch').waitFor();
  await page.click('[action="/logout"] button');
  await page.waitForURL(baseURL+'/login');
  await page.goBack();
  assert.equal(page.url(),baseURL+'/login');
  assert.equal(await page.locator('#transactions .item, .avatar').count(),0);
  assert.match(ledger.headers()['cache-control'],/no-store/);
});

test('a signed-out session cannot commit a pending form', async t => {
  const [page, other] = await demo(t);
  await page.goto('/entry');
  await page.click('.language');
  await page.waitForSelector('html[lang=ar]');
  await page.fill('#amount','1');
  await page.fill('#note','Private draft');
  const form = await page.locator('#entry').evaluate(f => Object.fromEntries(new FormData(f)));
  await other.goto('/');
  await other.click('[action="/logout"] button');
  await other.waitForURL(baseURL+'/login');
  const json = await page.request.post('/entry', {form,headers:{Accept:'application/json'},maxRedirects:0});
  assert.equal(json.status(),419);
  assert.match(json.headers()['content-type'],/application\/json/);
  const response = await submitEntry(page);
  assert.equal(response.status(),419);
  assert.match(response.headers()['cache-control'],/no-store/);
  assert.match(await page.innerText('body'),/انتهت صلاحية النموذج/);
  assert.doesNotMatch(await page.innerText('body'),/Private draft/);
  await page.click('main a.primary');
  await page.waitForURL(baseURL+'/login');
  await page.goto('/transactions');
  assert.equal(page.url(),baseURL+'/login');
});
