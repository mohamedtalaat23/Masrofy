// node tests/batch6.cjs <disposable-app-url> <static-docs-url>
// As in batch4.cjs, set MASROFY_BATCH4_DB to the disposable app's SQLite file.
const assert=require('node:assert/strict');
const {randomUUID}=require('node:crypto');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const verifyRegistration=require('./verify-registration.cjs');
const [base,docs]=process.argv.slice(2);
for(const url of [base,docs]) assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(url));
assert.notEqual(base,docs);
const db=process.env.MASROFY_BATCH4_DB;
assert(db && require('node:path').isAbsolute(db) && require('node:fs').existsSync(db));

async function calculator(p){
  await p.click('[data-open=preview]');
  const input=p.locator('#calculator [name=amount]');
  const result=p.locator('#calculator .result');
  for(const value of ['-100','0','0.00','10.555','abc','100000000','1e2','1,000','.5','10.','   ']){
    await input.fill(value);
    assert.equal(await result.innerText(),'Enter a positive amount with up to 8 whole digits and 2 decimals.',value);
    assert.equal(await result.locator('.line').count(),0);
    assert(await input.evaluate(e=>e.validity.customError));
  }
  for(const [value,remaining] of [['','1,200'],['874.50','325.50'],['874.95','325.05'],[' 874.5 ','325.50'],['0.01','1,199.99']]){
    await input.fill(value);
    assert.equal(await result.locator('.line b').first().innerText(),remaining+' EGP');
    assert.equal(await input.evaluate(e=>e.validity.customError),false);
  }
}

async function printTour(p){
  await p.goto(docs+'/reports.html');
  const notice=p.locator('.print-only');
  assert.equal(await notice.textContent(),'Fictional preview data — static Masrofy tour (not a live financial report).');
  for(const theme of ['light','dark']){
    await p.emulateMedia({media:'screen'});
    if(await p.locator('html').getAttribute('data-bs-theme')!==theme) await p.click('.theme-toggle');
    assert.equal(await p.locator('html').getAttribute('data-bs-theme'),theme);
    assert(await notice.isHidden());
    await p.emulateMedia({media:'print'});
    await notice.waitFor({state:'visible'});
    await p.evaluate(()=>Promise.allSettled(document.getAnimations().map(a=>a.finished)));
    assert(await notice.evaluate(el=>{
      const r=el.getBoundingClientRect();
      return getComputedStyle(el).color==='rgb(19, 42, 57)' &&
        getComputedStyle(document.body).backgroundColor==='rgb(255, 255, 255)' &&
        r.left>=0 && r.right<=innerWidth && el.scrollHeight<=el.clientHeight && el.scrollWidth<=el.clientWidth;
    }));
    const pdf=await p.pdf({format:'A4',preferCSSPageSize:true});
    assert.equal(pdf.subarray(0,5).toString(),'%PDF-');
  }
}

function history(email){
  // The app only creates current plans. Verify the fresh account before seeding older months.
  execFileSync('php',['-r',String.raw`
    $db=new PDO('sqlite:'.$argv[1]);
    $q=$db->prepare('SELECT id FROM users WHERE email=?');
    $q->execute([$argv[2]]);
    $user=$q->fetchColumn();
    if(!$user) throw new Exception('Not the database for this run');
    $db->beginTransaction();
    $insert=$db->prepare('INSERT INTO monthly_plans(user_id,month_start,opening_piastres,reserve_piastres) VALUES(?,?,?,0)');
    foreach(['2020-01-01'=>10001,'2020-02-01'=>10000,'2020-03-01'=>10001] as $month=>$opening){
        $insert->execute([$user,$month,$opening]);
    }
    $db->commit();
  `,db,email]);
}

(async()=>{
  const browser=await chromium.launch({channel:'chrome',headless:true});
  try {
    const context=await browser.newContext({viewport:{width:1280,height:820}});
    context.setDefaultTimeout(6000);
    const p=await context.newPage();
    const errors=[];
    context.on('weberror',e=>errors.push(e.error().message));
    const go=async path=>assert.equal((await p.goto(base+path)).status(),200,path);
    const data=selector=>p.locator(selector).evaluate(f=>Object.fromEntries(new FormData(f)));
    async function post(path,form){
      const res=await p.request.post(base+path,{form,headers:{Referer:p.url()},maxRedirects:0});
      assert.equal(res.status(),302);
      const url=new URL(res.headers().location,base);
      assert.equal(url.origin,base);
      await go(url.pathname+url.search);
    }

    await go('/login');
    await p.click('form[action="/demo"] button');
    await calculator(p);
    await p.fill('#preview-amount','1300');
    await p.click('#calculator .primary');
    await p.waitForSelector('#preview-shortfall');
    const review=await data('#calculator');
    assert.equal(review.reviewed_shortfall,'10000');
    // Even with a current balance version, a mismatched reviewed total must roll back.
    await post('/entry',{...review,ack:'1',reviewed_shortfall:'9999'});
    assert.match(await p.innerText('#calculator .alert-danger'),/changed.*Total shortfall of EGP 100\./);
    assert.equal(await p.locator('#preview-shortfall').count(),0);
    assert.equal((await data('#calculator')).version,review.version);
    await p.click('#calculator .primary');
    await p.check('#preview-shortfall');
    await p.fill('#preview-amount','1400');
    const reset=await data('#calculator');
    assert(!('ack' in reset) && !('reviewed_shortfall' in reset));
    await p.click('#calculator [data-close]');
    console.log('PASS app calculator validation, reviewed amount mismatch and recovery');

    await go('/goals');
    const goal='.goalpanel:first-child';
    const create=goal+' > form[action="/save"]';
    const correction=goal+' details form';
    const count=await p.locator(goal+' details .line').count();
    const k1={...await data(create),amount:'200'};
    await post('/save',k1);
    const k2={...await data(correction),amount:'100'};
    assert(k2.correction_version && k2.key!==k1.key);
    await post('/save',k2);
    assert.equal((await data(correction)).amount,'100.00');
    await post('/save',k1);
    assert.equal(await p.locator(goal+' details .line').count(),count+1);
    assert.equal((await data(correction)).amount,'100.00');
    await post('/save',{...await data(correction),amount:'75'});
    async function stale(form){
      await post('/save',form);
      assert.match(await p.innerText('.alert-danger'),/contribution or balance changed/);
      assert(await p.isVisible(correction));
      assert.equal((await data(correction)).amount,'75.00');
      assert.equal(await p.innerText(goal+' details .line:first-of-type b'),'75 EGP');
    }
    await stale(k2);
    const pending={...await data(correction),amount:'90'};
    const missing={...pending};
    delete missing.correction_version;
    await stale(missing);
    console.log('PASS original creation replay, superseded correction and missing token');

    await go('/entry');
    await p.fill('#amount','1');
    await p.fill('#note','0');
    await p.click('#entry .primary');
    const zero=p.locator('.item[data-note="0"]');
    assert.equal(await zero.locator('.flex-grow-1 b').innerText(),'0');
    assert(await zero.getByLabel('Edit 0',{exact:true}).isVisible());
    await p.fill('#note-search','0');
    assert(await zero.isVisible());
    assert.equal(await p.locator('.item:visible').count(),1);
    await go('/');
    assert.equal(await p.locator('.item .flex-grow-1 b').first().innerText(),'0');
    await go('/goals');
    await stale(pending);
    console.log('PASS literal zero note, search, overview and correction after balance change');

    await p.click('form.account button');
    await go('/register');
    const email=randomUUID()+'@example.invalid',password=randomUUID();
    for(const [id,value] of Object.entries({name:'Reserve test',email,password,password_confirmation:password})){
      await p.fill('#'+id,value);
    }
    await p.click('form.stack button');
    await verifyRegistration(p,base,email);
    await p.fill('#opening','200');
    await p.fill('#reserve','100');
    await p.fill('#label','Transport');
    await p.click('#monthly-plan .primary');
    await p.waitForSelector('.hero');
    await go('/entry');
    await p.fill('#amount','130');
    await p.fill('#note','Bus');
    await p.check('#use-reserve');
    await p.click('#entry .primary');
    await p.getByLabel('Edit Bus',{exact:true}).click();
    await p.uncheck('#use-reserve');
    await p.click('#entry .primary');
    assert.match(await p.innerText('.alert-danger'),/Total shortfall of EGP 30\./);
    await p.check('#shortfall');
    const before=await data('#entry');
    assert.equal(before.reviewed_shortfall,'3000');

    const other=await context.newPage();
    await other.goto(base+'/plan');
    await other.fill('#reserve','120');
    await other.click('#monthly-plan .primary');
    assert.equal(await other.innerText('.hero .big'),'70 EGP');
    assert.equal(await other.innerText('.heroBottom div:last-child b'),'0 EGP');
    await other.close();

    await p.click('#entry .primary');
    assert.match(await p.innerText('.alert-danger'),/plan or balance changed.*Total shortfall of EGP 50\./);
    assert.notEqual((await data('#entry')).version,before.version);
    assert.equal(await p.locator('#shortfall').count(),0);
    assert.equal(await p.locator('.panel .line b').first().innerText(),'70 EGP');
    assert.equal(await p.isChecked('#use-reserve'),false);
    await p.click('#entry .primary');
    assert.equal((await data('#entry')).reviewed_shortfall,'5000');
    await p.check('#shortfall');
    await p.click('#entry .primary');
    await p.waitForSelector('[aria-label="Edit Bus"]');
    await go('/');
    assert.equal(await p.innerText('.hero .big'),'-50 EGP');
    console.log('PASS two-tab exhausted reserve, stale 30 EGP rollback and fresh 50 EGP confirmation');

    history(email);
    for(const [month,direction] of [['02','Down'],['03','Up']]){
      await go('/reports?month=2020-'+month+'-01');
      const free=p.locator('[data-metric=free]');
      assert.equal(await free.locator('.trend small').innerText(),direction);
      assert.equal(await free.locator('[role=cell]:last-child span:last-child').innerText(),'<0.1%');
    }
    console.log('PASS one-piastre historical changes in both directions');

    await p.goto(docs+'/index.html');
    await calculator(p);
    await p.click('#calculator .primary');
    await printTour(p);
    assert.deepEqual(errors,[]);
    console.log('PASS tour calculator and print-only fictional data notice in both themes, with in-memory PDFs');
  } finally {
    await browser.close();
  }
})().catch(e=>{console.error(e);process.exitCode=1});
