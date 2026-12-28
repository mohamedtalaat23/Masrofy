// Run against the isolated app and static tour, in that order.
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const [base, tour] = process.argv.slice(2);
for (const url of [base,tour]) assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(url));

async function charts(page) {
  const slices = page.locator('#insights .slice-label');
  assert(await slices.count() > 0);
  for (const slice of await slices.all()) {
    const name = await slice.innerText()+' · '+await slice.getAttribute('data-value');
    assert(await slice.and(page.getByRole('button',{name,exact:true})).isVisible(),name);
  }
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
  const daily=page.locator('.daily-graph');
  const monthly=page.locator('.span-wide');
  const points=monthly.locator('.plot-point');
  await daily.locator('summary').click();
  await monthly.locator('summary').click();
  await toggle.press('Enter');
  await page.locator('.slice-label').first().click();
  assert(await page.locator('.series-selector [aria-pressed=true]').evaluate(el=>el===document.activeElement));
  assert(await monthly.locator('.figure-grid').isVisible());
  await page.click('[data-period="3"]');
  assert.equal(await points.count(),3);
  assert.equal(await monthly.locator('.figures[open] [role=row]').count(),4);
  assert(await daily.locator('.figure-grid').isVisible());
  assert.equal(await toggle.getAttribute('aria-expanded'),'true');
  assert.match(await daily.locator('.plot-point').first().getAttribute('aria-label'),/^01 Dec 2026 ≈/);

  const tip=monthly.locator('.plot-tip');
  await points.last().focus();
  await points.nth(1).hover();
  assert.equal(await tip.textContent(),await points.nth(1).getAttribute('aria-label'));
  await page.mouse.move(1,1);
  assert.equal(await tip.textContent(),await points.last().getAttribute('aria-label'));
  await page.keyboard.press('Home');
  assert.match(await tip.textContent(),/No plan/);
  await page.keyboard.press('ArrowRight');
  assert.match(await tip.textContent(),/Expenses 0 EGP/);
  await page.keyboard.press('End');
  assert.equal(await monthly.locator('.plot-point[tabindex="0"]').count(),1);
  assert(await points.last().evaluate(el=>el===document.activeElement));
  const viewport=page.viewportSize();
  await page.setViewportSize({width:320,height:568});
  await daily.locator('.scroll-hint').waitFor({state:'visible'});
  assert(await daily.locator('.plot-wrap').evaluate(el=>el.scrollWidth>el.clientWidth));
  const largerText=await page.addStyleTag({content:'html {font-size:200%}'});
  await page.waitForFunction(()=>[...document.querySelectorAll('.plot-point small')].every(label=>{
    const box=label.getBoundingClientRect();
    return box.width<=label.parentElement.getBoundingClientRect().width+1 &&
      box.bottom<=label.closest('.plot-wrap').getBoundingClientRect().bottom+1;
  }));
  await largerText.evaluate(style=>style.remove());
  await page.setViewportSize(viewport);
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
    console.log('PASS chart contrast, zero bars, disclosure state, date navigation and tour search');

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
    await go('/');
    await p.click('[data-open=preview]');
    await p.fill('#preview-amount','1500');
    await p.fill('#preview-note','Discarded purchase');
    await p.click('#calculator .primary');
    await p.waitForSelector('#calculator [name=ack]');
    await p.keyboard.press('Escape');
    await p.waitForSelector('#calculator [name=ack]',{state:'detached'});
    const prompts=[];
    const dismiss=async dialog=>{prompts.push(dialog.message());await dialog.dismiss()};
    p.on('dialog',dismiss);
    await p.click('.language');
    p.off('dialog',dismiss);
    assert.deepEqual(prompts,[],'closing a recovered purchase discarded its draft');
    await p.waitForSelector('html[lang=en]');
    await p.click('.language');
    await p.waitForSelector('html[lang=ar]');
    console.log('PASS closing a rejected purchase clears its draft before switching language');

    await go('/entry');
    await p.fill('#amount','0.10');
    await p.click('#entry .primary');
    await p.waitForURL(base+'/transactions');
    const row=p.locator('.rows .item').first();
    const label=await row.locator('.flex-grow-1 b').innerText();
    assert.match(label,/[\u0600-\u06ff]/);
    assert.equal(await row.locator('a').getAttribute('aria-label'),'عدّل '+label);
    assert.deepEqual(await p.evaluate(()=>[
      window.masrofyText('Edit May moved to the archive.'),
      window.masrofyText('Hello, June restored to your goals.')
    ]),['Edit May اتنقل للأرشيف.','Hello, June رجع لأهدافك.']);
    await go('/reports');
    assert.match(await p.innerText('.daily-graph .plot-tip'),/0\.10 جنيه/);
    assert.match(await p.innerText('.ring b'),/1,000\.10 جنيه/);
    await p.setViewportSize({width:390,height:844});
    await p.waitForSelector('#expense-scroll');
    assert.equal(await p.getAttribute('.table-responsive','aria-describedby'),'expense-scroll');
    await go('/transactions');
    await p.addStyleTag({content:'html {font-size:200%}'});
    for (const width of [390,320,1024]) {
      await p.setViewportSize({width,height:844});
      await p.evaluate(()=>document.fonts.ready);
      assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'enlarged Arabic ledger '+width);
      await p.locator('nav a').first().focus();
      for (let i=0;i<5;i++) {
        if (i) await p.keyboard.press('Tab');
        assert(await p.locator('nav a').nth(i).evaluate(a=>{
          const r=a.getBoundingClientRect();
          return a===document.activeElement && r.left>=-1 && r.right<=innerWidth+1 && a.scrollWidth<=a.clientWidth+1;
        }),'focused destination '+i+' at '+width);
      }
      assert(await p.locator('#note-search').evaluate(input=>{
        const icon=input.parentElement.querySelector('i').getBoundingClientRect();
        return parseFloat(getComputedStyle(input).paddingInlineStart)>icon.width+12;
      }),'search text clears the icon');
    }
    console.log('PASS scroll hint, enlarged Arabic ledger and full dock focus visibility');
    assert.deepEqual(errors,[]);
    console.log('PASS English and Arabic calculator and savings validation');
  } finally {await browser.close()}
})().catch(error=>{console.error(error);process.exitCode=1});
