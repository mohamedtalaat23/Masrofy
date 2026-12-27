// Run with a disposable, demo-enabled local application.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const base=process.argv[2];
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));

(async()=>{
  const browser=await chromium.launch({channel:'chrome',headless:true});
  try {
    const context=await browser.newContext({baseURL:base});
    const page=await context.newPage();
    const other=await context.newPage();
    const form=selector=>page.locator(selector).first().evaluate(f=>Object.fromEntries(new FormData(f)));
    async function post(path,values){
      const response=await page.request.post(path,{form:values,maxRedirects:0,headers:{Referer:page.url()}});
      assert.equal(response.status(),302);
      const url=new URL(response.headers().location,base);
      assert.equal(url.origin,base);
      assert.equal((await page.goto(url.href)).status(),200);
    }
    async function balance(piastres){
      await other.goto('/');
      assert.equal(await other.getAttribute('#calculator','data-free'),String(piastres));
    }

    await page.goto('/login');
    await page.click('[action="/demo"] button');
    await page.goto('/goals');
    const laptop=page.locator('.goalpanel').first();
    await laptop.locator('.contribution input[name=amount]').fill('200');
    assert.match(await laptop.innerText('.contribution-preview'),/1,000 EGP available/);
    await other.goto('/entry');
    await other.fill('#amount','900');
    await other.click('#entry .primary');
    await laptop.locator('.contribution button').click();
    assert.match(await page.innerText('.alert-danger'),/changed/);
    assert.equal(await laptop.locator('.contribution input[name=amount]').inputValue(),'200');
    assert.match(await laptop.innerText('.contribution-preview'),/100 EGP available/);
    await balance(30000);

    // A nonfinancial goal edit also requires a fresh decision.
    await other.goto('/goals');
    await other.locator('.manage-link').first().click();
    await other.fill('#name','New computer');
    await other.click('[action="/edit-goal"] button');
    await laptop.locator('.contribution button').click();
    assert.match(await page.innerText('.alert-danger'),/changed/);
    assert.match(await laptop.innerText(),/New computer/);
    await balance(30000);
    const fresh=await form('.contribution');
    await post('/save',fresh);
    await post('/save',fresh);
    await balance(10000);
    console.log('PASS balance and goal changes refresh the savings preview, and retries save once');

    const goal={...await form('#create form'),name:'Desk',amount:'400'};
    await post('/goal',{...goal,amount:'0'});
    assert.equal((await form('#create form')).key,goal.key);
    await post('/goal',goal);
    await post('/goal',goal);
    const desks=page.locator('.goalpanel').filter({hasText:'Desk'});
    assert.equal(await desks.count(),1);
    await post('/goal',{...goal,key:(await form('#create form')).key});
    assert.equal(await desks.count(),2);
    console.log('PASS goal retry protection and distinct intentional submissions');

    for(const [path,selector] of [['/entry','#entry'],['/','#calculator']]){
      await page.goto(path);
      const original={...await form(selector),amount:'15',note:'Temporary purchase'};
      await post('/entry',original);
      await page.getByLabel('Edit Temporary purchase').click();
      await post('/delete',await form('.remove'));
      await balance(10000);
      await post('/entry',original);
      assert.equal(await page.getByText('Temporary purchase',{exact:true}).count(),0);
      await balance(10000);
    }
    console.log('PASS deleted ordinary and calculator purchases stay deleted after retries');

    await page.goto('/entry');
    const expense={...await form('#entry'),amount:'500',category:'3',note:'Books'};
    await post('/entry',{...expense,ack:'1'});
    const review=await form('#entry');
    assert.notEqual(review.key,expense.key);
    assert.equal(review.reviewed_shortfall,'40000');
    assert(review.review);
    await balance(10000);
    for(const change of [{category:'1'},{date:'2026-12-21'},{note:'Food'},{key:expense.key},{review:''}]){
      await post('/entry',{...review,...change,ack:'1'});
      assert.match(await page.innerText('.alert-danger'),/changed/);
      await balance(10000);
    }
    await post('/entry',{...review,ack:'1'});
    await balance(-40000);
    console.log('PASS required shortfall review and exact category, date, note and impact binding');
  } finally {
    await browser.close();
  }
})().catch(error=>{console.error(error);process.exitCode=1});
