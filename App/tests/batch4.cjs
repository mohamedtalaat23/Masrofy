// Run with PHP on PATH and MASROFY_BATCH4_DB set to the disposable server's SQLite path.
// The only direct inserts are historical fixtures for a new, randomly named test account.
const assert=require('node:assert/strict');
const {randomUUID}=require('node:crypto');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const verifyRegistration=require('./verify-registration.cjs');
const base=process.argv[2];
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
const db=process.env.MASROFY_BATCH4_DB;
assert(db && require('node:path').isAbsolute(db) && require('node:fs').existsSync(db),
  'Set MASROFY_BATCH4_DB to the absolute path of the disposable test SQLite file');

const header='Date,Category,Description,Amount (EGP),Uses reserve';
const csvUrl=month=>'/reports?month='+month+'-01&format=csv';
async function csv(page,month){
  const res=await page.request.get(base+csvUrl(month),{maxRedirects:0});
  assert.equal(res.status(),200);
  const h=res.headers();
  assert.equal(h['content-type'],'text/csv; charset=UTF-8');
  assert.equal(h['content-disposition'],'attachment; filename="masrofy-expenses-'+month+'.csv"');
  assert.equal(h['x-content-type-options'],'nosniff');
  assert.deepEqual(h['cache-control'].split(/,\s*/).sort(),['no-store','private']);
  const data=await res.body();
  assert(data.toString('utf8').startsWith(header+'\r\n'));
  assert.doesNotMatch(data.toString('utf8'),/Deprecated|Warning|fputcsv/i);
  // Use a real CSV reader so embedded quotes, commas and newlines are tested.
  const result=JSON.parse(execFileSync('php',['-r',String.raw`
    $rows=[];
    while(($row=fgetcsv(STDIN,0,',','"',''))!==false) $rows[]=$row;
    echo json_encode($rows,JSON_THROW_ON_ERROR);
  `],{input:data,encoding:'utf8'}));
  assert.deepEqual(result.shift(),header.split(','));
  if(!result.length) assert.equal(data.toString(),header+'\r\n');
  return result;
}

function history(email){
  // UI writes are deliberately limited to the current month. Use the registered
  // account's random address to verify this database belongs to this test run.
  execFileSync('php',['-r',String.raw`
    $db=new PDO('sqlite:'.$argv[1]);
    $query=$db->prepare('SELECT id FROM users WHERE email=?');
    $query->execute([$argv[2]]);
    $user=$query->fetchColumn();
    if(!$user) throw new Exception('Not the database for this run');
    $db->beginTransaction();
    $plan=$db->prepare('INSERT INTO monthly_plans(user_id,month_start,opening_piastres,reserve_piastres) VALUES(?,?,?,?)');
    $entry=$db->prepare('INSERT INTO transactions(monthly_plan_id,category_id,amount_piastres,entry_date,note,submission_key) VALUES(?,?,?,?,?,?)');
    $categories=$db->query("SELECT name,id FROM categories WHERE user_id IS NULL")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach(['2024-10'=>10000,'2024-12'=>0,'2025-01'=>-1000,'2025-02'=>-3000,'2025-03'=>4000] as $month=>$free){
        $plan->execute([$user,$month.'-01',max(0,$free),max(0,-$free)]);
        if($month==='2024-10'){
            $id=$db->lastInsertId();
            $entry->execute([$id,$categories['Food'],5,'2024-10-02',"  +cmd, \"quoted\"\nnext line",$argv[3]]);
        }
    }
    $plan->execute([$user,'2025-04-01',10000,0]);
    $id=$db->lastInsertId();
    $entry->execute([$id,$categories['Food'],1235,'2025-04-02',null,$argv[4]]);
    $entry->execute([$id,$categories['Books'],8765,'2025-04-02',null,$argv[5]]);
    $db->commit();
  `,db,email,randomUUID(),randomUUID(),randomUUID()]);
}

(async()=>{
  const browser=await chromium.launch({channel:'chrome',headless:true});
  try {
    const p=await browser.newPage({viewport:{width:1280,height:820}});
    p.setDefaultTimeout(6000);
    const errors=[];
    p.on('pageerror',err=>errors.push(err.message));
    const go=async path=>{
      assert.equal((await p.goto(base+path)).status(),200,path);
      await p.evaluate(()=>document.fonts.ready);
    };
    const data=selector=>p.locator(selector).evaluate(f=>Object.fromEntries(new FormData(f)));
    const send=async(path,form)=>{
      const res=await p.request.post(base+path,{form,headers:{Referer:p.url()},maxRedirects:0});
      assert.equal(res.status(),302,path);
      return new URL(res.headers().location,base).pathname;
    };
    async function entry(category,amount,note,reserve='0'){
      await go('/entry');
      await p.selectOption('#kind',{label:category});
      const destination=await send('/entry',{...await data('#entry'),amount,note,reserve});
      if(amount==='99999999.99'){
        assert.equal(destination,'/entry');
        await go('/entry');
        const review=await data('#entry');
        assert(review.review && review.reviewed_shortfall);
        assert.equal(await send('/entry',{...review,ack:'1'}),'/transactions');
      } else assert.equal(destination,'/transactions');
    }
    async function metric(page,key,values){
      const row=page.locator('[data-metric="'+key+'"]');
      const actual=await row.locator('[role=cell]').evaluateAll(cells=>cells.map(c=>
        c.children[1].innerText.trim().replace(/\s+/g,' ')));
      assert.deepEqual(actual,values,key);
      if(values[3]==='—') assert.match(await row.textContent(),/Percentage change not applicable/);
    }
    const guest=await p.request.get(base+csvUrl('2026-12'),{maxRedirects:0});
    assert.equal(guest.status(),302);
    assert.equal(new URL(guest.headers().location,base).pathname,'/login');
    await go('/login');
    await p.click('[action="/demo"] button');
    await p.waitForSelector('.hero');
    const overview=await p.innerText('main');
    await go('/entry');
    const version=(await data('#entry')).version;
    await go('/reports');
    const link=p.getByRole('link',{name:'Export CSV'});
    assert.equal(await link.getAttribute('href'),csvUrl('2026-12'));
    await p.focus('#print-report');
    await p.keyboard.press('Tab');
    assert(await link.evaluate(el=>el.matches(':focus-visible')));
    assert.equal(await p.locator('select option').count(),2);
    const expected=[
      ['2026-12-21','Food','Campus lunch','85.00','No'],
      ['2026-12-19','Entertainment','Movie night','160.00','No'],
      ['2026-12-17','Shopping','Study supplies','185.00','No'],
      ['2026-12-12','Food','Groceries','260.00','No'],
      ['2026-12-06','Books','Course books','310.00','No']
    ];
    assert.deepEqual(await csv(p,'2026-12'),expected);
    assert.deepEqual(await csv(p,'2026-11'),[]);
    for(const query of ['format=xlsx','format=cv','format=CSV','format=%20csv','format[]=csv','format=csv&month=bad']){
      const res=await p.request.get(base+'/reports?'+query,{maxRedirects:0});
      assert([404,422].includes(res.status()),query);
    }
    assert.match((await p.request.get(base+'/reports?format=')).headers()['content-type'],/text\/html/);
    assert.equal((await p.request.get(base+csvUrl('2026-10'))).status(),404);
    console.log('PASS CSV headers, authentication, exact December expenses, empty November and invalid queries');

    assert.match(await p.innerText('#comparison-period'),/December 2026 \(Month to date\) vs\. November 2026/);
    assert.equal(await p.locator('[data-metric]').count(),4);
    await metric(p,'income',['500 EGP','0 EGP','+500 EGP Up','—']);
    await metric(p,'expenses',['1,000 EGP','0 EGP','+1,000 EGP Up','—']);
    await metric(p,'saved',['0 EGP','3,400 EGP','-3,400 EGP Down','-100%']);
    await metric(p,'free',['1,200 EGP','100 EGP','+1,100 EGP Up','+1100%']);
    assert.match(await p.innerText('.goal[data-icon=book]'),/31%/);
    assert.match(await p.innerText('.slice-label[data-icon=book]'),/31\.0%/);
    const totals=await p.innerText('.grid2');

    async function layout(){
      for(const dark of [false,true]){
        if(await p.getAttribute('.theme-toggle','aria-pressed')!==String(dark)) await p.click('.theme-toggle');
        await p.evaluate(()=>Promise.allSettled(document.getAnimations().map(a=>a.finished)));
        assert.equal(await p.getAttribute('html','data-bs-theme'),dark?'dark':'light');
        for(const width of [360,900,950,1280]){
          await p.setViewportSize({width,height:820});
          assert((await link.boundingBox()).height>=44);
          const issues=await p.evaluate(()=>{
            const faults=[];
            const lum=c=>c.match(/\d+/g).slice(0,3).map(v=>v/255)
              .map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4)
              .reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);
            const surface=lum(getComputedStyle(document.querySelector('.comparison')).backgroundColor);
            const color=s=>getComputedStyle(document.querySelector(s)).color;
            if(color('[data-metric=income] .trend')===color('[data-metric=expenses] .trend')) faults.push('expense styling');
            if(document.documentElement.scrollWidth>innerWidth) faults.push('page width');
            for(const el of document.querySelectorAll('.heading .actions,.heading button,#export-csv,.comparison,.comparison-row,.comparison [role=cell],.comparison b,.comparison span,.comparison small')){
              const r=el.getBoundingClientRect();
              if(!r.width || r.width<=1 || el.closest('.comparison-head')?.offsetWidth===1) continue;
              if(el.scrollWidth>el.clientWidth+1 || r.left<0 || r.right>innerWidth+1) faults.push('overflow '+el.className);
              if(el.closest('.comparison')){
                const style=getComputedStyle(el),text=lum(style.color);
                if((Math.max(text,surface)+.05)/(Math.min(text,surface)+.05)<4.5) faults.push('contrast '+el.className);
                if(style.fontVariantNumeric!=='tabular-nums') faults.push('numeric style');
              }
            }
            return faults;
          });
          assert.deepEqual(issues,[],width+' dark='+dark+' '+issues.join(', '));
        }
        await p.setViewportSize({width:794,height:1123});
        await p.emulateMedia({media:'print'});
        assert(await p.evaluate(()=>{
          const css=s=>getComputedStyle(document.querySelector(s));
          return css('#export-csv').display==='none' && css('#print-report').display==='none'
            && css('.comparison').backgroundColor==='rgb(255, 255, 255)'
            && css('.comparison .trend').color==='rgb(19, 42, 57)'
            && [...document.querySelectorAll('[data-metric]')].every(el=>
              el.offsetHeight>0 && getComputedStyle(el).breakInside==='avoid' && el.scrollWidth<=el.clientWidth+1);
        }));
        const pdf=await p.pdf({format:'A4',printBackground:false});
        assert(pdf.length>1000 && pdf.subarray(0,5).toString()==='%PDF-');
        await p.emulateMedia({media:'screen'});
      }
      await p.setViewportSize({width:1280,height:820});
      await p.click('.theme-toggle');
    }
    await layout();
    await go('/reports?month=2026-11-01');
    assert.equal(await link.getAttribute('href'),csvUrl('2026-11'));
    assert.match(await p.innerText('.comparison'),/No previous month available\./);
    assert.doesNotMatch(await p.innerText('.comparison'),/Month to date/);
    await go('/reports');
    assert.equal(await p.innerText('.grid2'),totals);
    await go('/entry');
    assert.equal((await data('#entry')).version,version);
    await go('/');
    assert.equal(await p.innerText('main'),overview);
    assert.match(overview,/120 EGP \/ day/);
    console.log('PASS exact monthly comparison, expense direction, contrasts, responsive print and current balance isolation');

    await go('/goals');
    const laptop=p.locator('.goalpanel').filter({hasText:'New laptop'});
    await laptop.locator('[name=amount]').fill('200');
    await laptop.getByText('Save money').click();
    await go('/reports');
    await metric(p,'saved',['200 EGP','3,400 EGP','-3,200 EGP Down','-94.1%']);
    await entry('Income · Gift','1000','Extra income');
    await go('/goals');
    const trip=p.locator('.goalpanel').filter({hasText:'Summer trip'});
    await trip.locator('[name=amount]').fill('1600');
    await trip.getByText('Save money').click();
    await trip.getByRole('button',{name:'Archive goal'}).click();
    await p.waitForSelector('.alert-success');
    assert.equal(await trip.count(),0);
    await go('/reports');
    await metric(p,'saved',['1,800 EGP','3,400 EGP','-1,600 EGP Down','-47.1%']);
    assert.deepEqual(await csv(p,'2026-12'),expected);
    await go('/reports?month=2026-11-01');
    assert.match(await p.innerText('.grid2'),/-3,400 EGP/);
    console.log('PASS archived contributions still count in both months and stay out of CSV');

    await entry('Expense · Transport','125.50','=SUM(1,2)','1');
    await entry('Expense · Food','125.05','  +cmd, "quoted"');
    await entry('Expense · Books','0.05','Café, "books"\nالقاهرة');
    await entry('Expense · Food','99999999.99','');
    assert.deepEqual(await csv(p,'2026-12'),[
      ['2026-12-22','Food','','99999999.99','No'],
      ['2026-12-22','Books','Café, "books"\nالقاهرة','0.05','No'],
      ['2026-12-22','Food',"'"+'+cmd, "quoted"','125.05','No'],
      ['2026-12-22','Transport',"'=SUM(1,2)",'125.50','Yes'],
      ...expected
    ]);
    assert.deepEqual(await csv(p,'2026-11'),[]);
    await go('/reports');
    await layout();
    assert.match(await p.innerText('.slice-label[data-icon=cup-hot]'),/>99\.9%/);
    assert.match(await p.innerText('.slice-label[data-icon=book]'),/<0\.1%/);
    console.log('PASS protected formulas, UTF-8, quoted multiline notes, reserve indicators and large amounts');

    const other=await browser.newPage({viewport:{width:1280,height:820}});
    other.setDefaultTimeout(6000);
    await other.goto(base+'/register');
    const email=randomUUID()+'@example.invalid',password=randomUUID();
    await other.fill('#name','Comparison fixture');
    await other.fill('#email',email);
    await other.fill('#password',password);
    await other.fill('#password_confirmation',password);
    await other.click('form.stack button');
    await verifyRegistration(other,base,email);
    await other.waitForSelector('#opening');
    history(email);
    for(const [page,month] of [[p,'2024-10'],[other,'2026-11']]){
      const res=await page.request.get(base+csvUrl(month),{maxRedirects:0});
      assert.equal(res.status(),404);
      assert(!res.headers()['content-disposition']);
    }
    assert.deepEqual(await csv(other,'2024-10'),[
      ['2024-10-02','Food',"'"+'  +cmd, "quoted"\nnext line','0.05','No']
    ]);
    const historical=async month=>{
      assert.equal((await other.goto(base+'/reports?month='+month+'-01')).status(),200);
      assert.doesNotMatch(await other.innerText('.comparison'),/Month to date|Infinity|NaN/);
    };
    await historical('2024-12');
    assert.match(await other.innerText('.comparison'),/No previous month available\./);
    await historical('2025-01');
    assert.match(await other.innerText('#comparison-period'),/December 2024/);
    await metric(other,'income',['0 EGP','0 EGP','0 EGP No change','—']);
    await metric(other,'free',['-10 EGP','0 EGP','-10 EGP Down','—']);
    await historical('2025-02');
    await metric(other,'free',['-30 EGP','-10 EGP','-20 EGP Down','—']);
    await historical('2025-03');
    await metric(other,'free',['40 EGP','-30 EGP','+70 EGP Up','—']);
    await historical('2025-04');
    const food=other.locator('.slice-label[data-icon=cup-hot]');
    assert.equal(await food.getAttribute('data-share'),'12.35');
    assert.match(await other.innerText('.goal[data-icon=cup-hot]'),/12\.4%/);
    assert.match(await food.innerText(),/12\.4%/);
    await p.click('.language');
    await p.waitForSelector('html[dir=rtl] .meter-label');
    assert.deepEqual(await p.locator('.meter-label bdi[dir=ltr]').allTextContents(),['41%','24%']);
    console.log('PASS consistent share rounding, exact ring geometry and isolated RTL progress figures');
    assert.deepEqual(errors,[]);
    console.log('PASS cross-account isolation, skipped months, January boundary and zero/negative baselines');
  } finally {await browser.close()}
})();
