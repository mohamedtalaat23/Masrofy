// New planning UI and combined filters on a disposable, demo-enabled localhost server.
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const base = process.argv[2];
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));

(async()=>{
  const browser = await chromium.launch({channel:'chrome', headless:true});
  try {
    const page = await browser.newPage({viewport:{width:360,height:820}});
    const errors = [];
    page.on('pageerror',error=>errors.push(error.message));
    const go = async path => assert.equal((await page.goto(base+path)).status(),200);
    const fit = async () => assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    const visible = () => page.locator('#transactions .item:visible').count();
    await go('/login');
    await page.click('form[action="/demo"] button');
    await page.waitForSelector('#today-spending');
    assert.match(await page.innerText('#today-spending'),/120 EGP/);
    await fit();

    await go('/limits');
    const food = page.locator('.limit-list .tool-row').filter({hasText:'Food'});
    await food.locator('input[name=amount]').fill('300');
    await food.locator('button').click();
    await page.waitForSelector('.alert-success');
    assert.match(await food.innerText(),/45 EGP over limit/);
    await fit();

    await go('/transactions');
    await page.selectOption('#history-kind','income');
    assert.equal(await visible(),1);
    await page.selectOption('#history-kind','expense');
    await page.fill('#history-min','100');
    await page.fill('#history-max','300');
    assert.equal(await visible(),3);
    await page.fill('#history-from','2026-12-15');
    await page.fill('#history-to','2026-12-20');
    assert.equal(await visible(),2);
    await page.fill('#note-search','movie');
    assert.equal(await visible(),1);
    await page.click('#reset-history-filters');
    assert.equal(await visible(),6);
    await page.selectOption('#history-month','2026-11-01');
    await page.click('form[method=get] button');
    await page.waitForSelector('.alert-info');
    assert.match(await page.innerText('#transactions'),/Past month history is read-only/);
    assert.equal(await page.locator('#transactions .item a').count(),0);
    await fit();
    console.log('PASS monthly limits and combined history filters');

    await go('/recurring');
    await page.fill('#amount','30');
    await page.selectOption('#category','1');
    await page.selectOption('#frequency','weekly');
    await page.click('form[action="/tools/schedule"] button');
    await go('/');
    assert.match(await page.innerText('#budget-forecast'),/60 EGP/);
    assert.match(await page.innerText('#budget-forecast'),/1,440 EGP/);
    await page.click('[data-open="preview"]');
    await page.fill('#preview-amount','100');
    await page.click('#calculator .primary');
    await go('/');
    assert.match(await page.innerText('#today-spending'),/Left within today's guide\s*20 EGP/);
    await go('/entry');
    await page.fill('#amount','350');
    await page.selectOption('#kind','2');
    await page.check('#use-reserve');
    await page.click('#entry .primary');
    await go('/');
    assert.match(await page.innerText('#today-spending'),/Total spent today\s*450 EGP/);
    assert.match(await page.innerText('#today-spending'),/30 EGP over today's guide/);
    assert.match(await page.innerText('#budget-forecast'),/990 EGP/);
    await page.click('.theme-toggle');
    await fit();
    await page.click('.language');
    await page.waitForSelector('html[dir=rtl]');
    assert.match(await page.innerText('#today-spending'),/صرف النهارده/);
    await fit();
    await page.setViewportSize({width:1280,height:900});
    await fit();
    for(const path of ['/limits','/transactions','/settings']){await go(path);await fit();}
    assert.deepEqual(errors,[]);
    console.log('PASS forecast, original daily allowance, reserve coverage and mobile/desktop Arabic dark mode');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
