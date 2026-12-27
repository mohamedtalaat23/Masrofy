// Run with an isolated local demo database. See README.md.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const base = process.argv[2] || 'http://127.0.0.1:8787';
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));

(async () => {
  const browser = await chromium.launch({channel:'chrome',headless:true});
  try {
    const p = await browser.newPage({viewport:{width:1320,height:850}});
    const go = async path => assert.equal((await p.goto(base+path)).status(),200);
    const shot = async name => {
      if (!process.env.MASROFY_SCREENSHOTS) return;
      await p.evaluate(()=>document.fonts.ready);
      await p.screenshot({path:process.env.MASROFY_SCREENSHOTS+'/'+name+'.png',fullPage:true});
    };
    const form = loc => loc.evaluate(el => Object.fromEntries(new FormData(el)));
    const theme = p.getByRole('button',{name:'Dark mode'});
    const trip = p.locator('.goalpanel').filter({hasText:'Summer trip'});
    const errors=[];
    p.on('pageerror',error=>errors.push(error.message));
    p.setDefaultTimeout(5000);
    await go('/login');
    await theme.click();
    assert.equal(await theme.getAttribute('aria-pressed'),'true');
    await p.reload();
    assert.equal(await p.locator('html').getAttribute('data-bs-theme'),'dark');
    await p.click('[action="/demo"] button');
    await go('/goals');
    assert.equal(await p.locator('[action="/archive"]').count(),0);
    const incomplete=await form(trip.locator('[action="/save"]'));
    await p.request.post(base+'/archive',{form:incomplete,headers:{Referer:p.url()},maxRedirects:0});
    await go('/goals');
    assert.match(await p.innerText('body'),/Reach the target/);
    console.log('PASS incomplete goals stay active');

    // Add income to the demo so the remaining EGP 1,600 fits the budget.
    await go('/entry');
    await p.fill('[name=amount]','1000');
    await p.selectOption('#kind',{label:'Income · Gift'});
    await p.click('form.stack button');
    await go('/goals');
    await trip.locator('input[name=amount]').fill('1600');
    await trip.getByText('Save money').click();
    assert.match(await trip.innerText(),/4,000 of 4,000/);
    await shot('completed');
    const fields=await form(trip.locator('[action="/archive"]'));
    const correction=await form(trip.locator('details form'));
    await go('/reports');
    const report=await p.innerText('.grid2');
    await go('/goals');
    await trip.getByRole('button',{name:'Archive goal'}).click();
    assert.equal(await trip.count(),0);
    await go('/');
    assert.doesNotMatch(await p.innerText('body'),/Summer trip/);
    await go('/reports');
    assert.equal(await p.innerText('.grid2'),report);
    await shot('night-report');
    await go('/goals');
    await p.getByRole('link',{name:'Archive',exact:true}).click();
    await p.reload();
    await trip.locator('summary').click();
    assert.match(await trip.innerText(),/1,600 EGP/);
    assert.equal(await trip.locator('details form').count(),0);
    await shot('archived');
    const rejected=await p.request.post(base+'/save',{form:{...correction,amount:'10'},headers:{Referer:p.url()},maxRedirects:0});
    assert.equal(rejected.status(),302);
    assert.equal(rejected.headers().location,base+'/goals?archive=1');
    await p.reload();
    assert.match(await p.innerText('body'),/Restore the archived goal/);
    console.log('PASS archive, report reconciliation, history and edit protection');

    const other=await browser.newPage();
    await other.goto(base+'/login');
    await other.click('[action="/demo"] button');
    await other.goto(base+'/goals?archive=1');
    assert.match(await other.innerText('body'),/No archived goals yet/);
    const token=await other.locator('form.account input[name=_token]').inputValue();
    for(const path of ['/archive','/restore']){
      const r=await other.request.post(base+path,{form:{...fields,_token:token}});
      assert.equal(r.status(),404);
    }
    await other.close();
    await p.setViewportSize({width:360,height:820});
    await go('/goals?archive=1');
    await shot('night-mobile');
    await trip.getByRole('button',{name:'Restore goal'}).click();
    await go('/');
    assert.match(await p.innerText('body'),/Summer trip/);
    console.log('PASS private archive and restore');

    for (const width of [360,900,1280]){
      await p.setViewportSize({width,height:820});
      for(const path of ['/','/plan','/transactions','/goals','/goals?archive=1','/reports','/entry']){
        await go(path);
        assert.equal(await theme.getAttribute('aria-pressed'),'true');
        assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),width+path);
        assert(await p.evaluate(()=>getComputedStyle(document.body).backgroundColor==='rgb(16, 23, 39)'));
      }
    }
    await go('/');
    await p.click('[data-open]');
    await p.fill('#calculator input[name=amount]','200');
    await shot('night-preview');
    await p.keyboard.press('Escape');
    await theme.click();
    await p.reload();
    assert.equal(await theme.getAttribute('aria-pressed'),'false');
    assert.deepEqual(errors,[]);
    console.log('PASS light and dark themes, persistence and layout at 360, 900 and 1280px');
  } finally {await browser.close()}
})();
