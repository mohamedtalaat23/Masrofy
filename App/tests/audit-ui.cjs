// Run against the isolated app and static tour, in that order.
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const [base, tour] = process.argv.slice(2);
for (const url of [base,tour]) assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(url));

async function charts(page) {
  const selected = page.locator('#insights [aria-pressed=true]');
  for (const theme of ['light','dark']) {
    if (theme==='dark') await page.click('.theme-toggle');
    const ratios = await selected.evaluateAll(async buttons => {
      await Promise.allSettled(document.getAnimations().map(a=>a.finished));
      function luminance(rgb) {
        const channels=rgb.match(/\d+/g).slice(0,3).map(x=>Number(x)/255)
          .map(n=>n<=0.04045 ? n/12.92 : ((n+0.055)/1.055)**2.4);
        return channels[0]*.2126+channels[1]*.7152+channels[2]*.0722;
      }
      return buttons.map(button=>{
        const style=getComputedStyle(button);
        const x=luminance(style.color),y=luminance(style.backgroundColor);
        return (Math.max(x,y)+.05)/(Math.min(x,y)+.05);
      });
    });
    assert.equal(ratios.length,2);
    assert(Math.min(...ratios)>=4.5,theme+' contrast '+ratios);
  }
  const columns=page.locator('.span-wide .plot-point').last().locator('.column');
  const heights=await columns.evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().height));
  assert(heights[0]>0 && heights[1]>0 && heights[2]===0,JSON.stringify(heights));
  const toggle=page.locator('.meter-label').first();
  for (const n of [3,12]) {
    await page.click('[data-period="'+n+'"]');
    const detail=page.locator('#'+await toggle.getAttribute('aria-controls'));
    assert.equal(await toggle.getAttribute('aria-expanded'),'false');
    await toggle.press('Enter');
    assert.equal(await toggle.getAttribute('aria-expanded'),'true');
    assert(await detail.isVisible());
    await toggle.press('Space');
    assert(await detail.isHidden());
  }
  await page.click('.theme-toggle');
}

(async()=>{
  const browser=await chromium.launch({channel:'chrome',headless:true});
  try {
    const context=await browser.newContext({baseURL:base});
    const p=await context.newPage(), other=await context.newPage();
    const errors=[];
    p.on('pageerror',err=>errors.push(err.message));
    p.setDefaultTimeout(9000);
    const go=async path=>assert.equal((await p.goto(path)).status(),200,path);
    await go('/login');
    await p.click('form[action="/demo"] button');
    await go('/reports');
    await charts(p);
    await go(tour+'/reports.html');
    await charts(p);
    await go(tour+'/transactions.html');
    await p.fill('#note-search','lunch campus');
    assert.equal(await p.locator('.rows .item:visible').count(),0);
    await p.fill('#note-search','Campus lunch');
    assert.equal(await p.locator('.rows .item:visible').count(),1);
    console.log('PASS chart contrast, true zero bars, keyboard disclosure and tour search');

    await go('/categories');
    await p.fill('#name','Café');
    await p.click('[action="/tools/create-category"] button');
    const rename='[action="/tools/rename"]';
    const id=await p.inputValue(rename+' [name=id]');
    await other.goto('/recurring');
    await other.selectOption('#category',id);
    await other.fill('#amount','25');
    await other.fill('#note','Draft');
    const key=await other.inputValue('[name=key]');
    const old=await p.locator(rename).evaluate(f=>Object.fromEntries(new FormData(f)));
    await p.click('[action="/tools/retire"] button');
    const stale=await p.request.post('/tools/rename',{form:{...old,name:'Old edit'},maxRedirects:0});
    assert.equal(stale.status(),302);
    await go('/categories');
    assert.match(await p.innerText('.alert-danger'),/category changed/);
    assert.match(await p.innerText('[action="/tools/reactivate"]'),/Café/);
    await other.click('[action="/tools/schedule"] button');
    assert.equal(other.url(),base+'/recurring');
    assert.equal(await other.inputValue('#category'),'');
    assert.equal(await other.inputValue('#amount'),'25');
    assert.equal(await other.inputValue('#note'),'Draft');
    assert.equal(await other.inputValue('[name=key]'),key);
    await other.click('a[data-error]');
    assert(await other.locator('#category').evaluate(el=>el===document.activeElement));
    await other.selectOption('#category','1');
    await other.click('[action="/tools/schedule"] button');
    assert.match(await other.innerText('.alert-success'),/Schedule added/);
    await p.click('[action="/tools/reactivate"] button');
    assert.equal(await p.inputValue(rename+' [name=name]'),'Café');
    console.log('PASS archived categories reject stale renames and preserve schedule drafts');

    await go('/plan');
    const add=p.locator('#add-slot');
    await add.evaluate(button=>{for(let i=0;i<40;i++) button.click()});
    assert(await add.isDisabled());
    await p.locator('[data-remove-slot]').last().click();
    assert(await add.isEnabled());
    await add.click();
    const draft=await p.locator('#monthly-plan').evaluate(f=>{
      const data=Object.fromEntries(new FormData(f));
      for (const name of Object.keys(data)) if(name.startsWith('slots[')) delete data[name];
      for(let i=0;i<=40;i++){
        data['slots[r'+i+'][name]']='Draft '+i;
        data['slots[r'+i+'][amount]']='1';
      }
      return data;
    });
    assert.equal((await p.request.post('/plan',{form:draft,headers:{Referer:p.url()},maxRedirects:0})).status(),302);
    await go('/plan');
    assert.equal(await p.locator('.extra-slot').count(),40);
    assert.equal(await p.locator('.extra-slot input[maxlength]').last().inputValue(),'Draft 39');
    await p.click('a[data-error]');
    assert(await p.locator('#slots').evaluate(el=>el===document.activeElement));
    console.log('PASS reserve limit, retained drafts and error focus');

    for (const lang of ['en','ar']){
      await go('/');
      if(lang==='ar'){
        await p.click('.language');
        await p.waitForSelector('html[lang=ar]');
      }
      await p.click('[data-open=preview]');
      await p.fill('#preview-amount','1.234');
      assert(await p.locator('#preview-amount').evaluate(el=>el.validity.customError));
      await p.fill('#preview-amount','0.01');
      assert(await p.locator('#preview-amount').evaluate(el=>el.validity.valid));
      await go('/goals');
      const amount=p.locator('.contribution [name=amount]').first();
      for (const value of ['1e2','0.001','100000000','0']){
        await amount.fill(value);
        assert(await amount.evaluate(el=>!el.validity.valid),lang+' '+value);
      }
      await amount.fill('0.01');
      assert(await amount.evaluate(el=>el.validity.valid));
      assert.match(await p.locator('.contribution-preview').first().innerText(),/1,199\.99/);
    }
    assert.deepEqual(errors,[]);
    console.log('PASS English and Arabic calculator and savings validation');
  } finally {await browser.close()}
})().catch(error=>{console.error(error);process.exitCode=1});
