// Run on an isolated, empty migrated SQLite database shared by PHP and this test.
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const {randomUUID}=require('node:crypto');
const [base,tour]=process.argv.slice(2);
const db=process.env.MASROFY_BATCH4_DB;
assert(db && db===process.env.DB_DATABASE && process.env.DB_CONNECTION==='sqlite' && require('node:fs').existsSync(db));
for(const u of [base,tour]) assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(u));
const sql=(query,...params)=>JSON.parse(execFileSync('php',['-r',
  '$db=new PDO("sqlite:".$argv[1]);$s=$db->prepare($argv[2]);$s->execute(array_slice($argv,3));echo json_encode($s->fetchAll(PDO::FETCH_COLUMN));',
  db,query,...params.map(String)],{encoding:'utf8'}));
assert.deepEqual(sql('SELECT id FROM users'),[]);
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});
 const p=await browser.newPage({viewport:{width:360,height:820}});
 const errors=[];
 p.on('pageerror',e=>errors.push(e.message));
 p.setDefaultTimeout(5000);
 const go=async path=>assert.equal((await p.goto(base+path)).status(),200,path);
 const click=async selector=>{await p.locator(selector).first().click();await p.waitForLoadState('load')};
 const fits=async()=>assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),p.url());
 const free=async amount=>{await go('/');assert.equal(await p.getAttribute('#calculator','data-free'),String(amount))};
 const tool=action=>'form[action="/tools/'+action+'"]';
 const submit=action=>click(tool(action)+' button');
 const form=s=>p.locator(s).first().evaluate(f=>Object.fromEntries(new FormData(f)));
 const post=async (url,form)=>p.request.post(base+url,{form,maxRedirects:0,headers:{Referer:p.url()}});
 const shot=async name=>{if(process.env.MASROFY_SCREENSHOTS)await p.screenshot({path:process.env.MASROFY_SCREENSHOTS+'/'+name+'.png'})};
 try{
  await go('/login');await click('[action="/demo"] button');await free(120000);
  await go('/plan');await click('#add-slot');
  await p.fill('.extra-slot input[maxlength]','Study');await p.fill('.extra-slot input[type=number]','200');
  await click('#monthly-plan .primary');await free(100000);
  await go('/categories');await p.fill('#name','Lab');await submit('create-category');
  const id=await p.inputValue(tool('rename')+' [name=id]');
  await go('/entry');await p.selectOption('#kind',id);await p.fill('#amount','80');await p.fill('#note','Food');
  await click('#entry button.primary');await free(92000);
  await go('/categories');await p.fill(tool('rename')+' [name=name]','Lab fees');await submit('rename');
  await go('/reports');assert.match(await p.innerText('table'),/Lab fees/);
  await go('/recurring');
  for(const frequency of ['daily','weekly','monthly','yearly']){
   await p.fill('#amount','350');await p.selectOption('#category',id);await p.selectOption('#frequency',frequency);
   await submit('schedule');
  }
  await p.reload();assert.equal(await p.locator('a[href*="occurrence"]').count(),4);
  assert.deepEqual(sql('SELECT next_due FROM schedules ORDER BY id'),['2026-12-23','2026-12-29','2027-01-22','2027-12-22']);
  await free(92000);await go('/categories');
  assert.equal((await post('/tools/retire',{...await form(tool('retire')),replacement:'7'})).status(),302);
  assert.deepEqual(sql('SELECT DISTINCT category_id FROM schedules'),[Number(id)]);
  await p.selectOption('[name=replacement]','2');await submit('retire');
  assert.deepEqual(sql('SELECT DISTINCT category_id FROM schedules'),[2]);
  await go('/recurring');await click('a[href*="occurrence"]');assert.equal(await p.inputValue('#kind'),'2');
  await p.check('#use-reserve');await p.selectOption('#reserve-key','main');
  const old=await form('#entry');await click('#entry .primary');await free(87000);
  await post('/entry',{...old,key:randomUUID()});await free(87000);
  await go('/reports');assert.match(await p.innerText('table'),/Lab fees/);
  const report=JSON.parse(await p.textContent('#report-data'));
  assert.deepEqual(report.daily.at(-1),['2026-12-22',13000,12000,false]);assert(report.daily[0][3]);
  assert.equal(report.history['2026-12'][1],143000);
  for(const n of [3,6,12])await click('[data-period="'+n+'"]');
  await click('.slice-label');assert.match(await p.innerText('.series-selector [aria-pressed=true]'),/Transport/);
  await click('.plot-point');await click('.meter-label');await fits();
  await p.setViewportSize({width:1280,height:880});await p.locator('#insights').scrollIntoViewIfNeeded();await shot('analytics');
  await p.setViewportSize({width:360,height:820});
  await go('/');assert.match(await p.innerText('.notices'),/130 \/ 120 EGP/);
  assert.match(await p.innerText('.notices'),/Recurring transaction \(3\)/);
  await click('.language');await p.waitForSelector('html[dir=rtl]');
  assert.match(await p.innerText('.notices'),/130 \/ 120 جنيه/);
  assert.match(await p.innerText('.notices'),/معاملة متكررة \(3\)/);
  const unread=await p.innerText('.bell span');
  assert.match(await p.locator('.bell').ariaSnapshot(),/إشعارات/);
  const description=await p.getAttribute('.bell','aria-describedby');
  assert(description);
  const badge=await p.textContent('#'+description);
  assert(badge.includes(unread) && /غير مقروءة/.test(badge));
  await go('/reports');assert.match(await p.innerText('#insights'),/تقديري/);
  assert.deepEqual(JSON.parse(await p.textContent('#report-data')).daily.at(-1),report.daily.at(-1));
  await click('.language');await p.waitForSelector('html[dir=ltr]');
  await go('/recurring');
  const pendingLink = p.locator('[href*="occurrence="]').first();
  await pendingLink.click();
  await p.click('#entry .secondary');
  assert.equal(p.url(),base+'/recurring');
  for (const action of ['skip','stop']){
    const target = tool(action)+' button';
    const before = await p.locator(target).count();
    let prompt;
    p.once('dialog',async d=>{prompt=d.message();await d.dismiss()});
    await p.locator(target).first().click();
    assert.match(prompt,action==='skip'?/Skip this entry/:/Stop future entries/);
    assert.equal(await p.locator(target).count(),before);
    p.once('dialog',d=>d.accept());
    await submit(action);
    assert.equal(await p.locator(target).count(),before-1);
  }
  sql("INSERT INTO occurrences(schedule_id,due,status) VALUES(1,'2026-11-30','pending')");
  await go('/recurring');assert.match(await p.innerText('main'),/Overdue/);
  await click('a[href*="occurrence"]');assert.equal(await p.inputValue('#date'),'2026-12-22');
  await p.fill('#amount','50');await p.check('#use-reserve');await p.selectOption('#reserve-key',{index:1});
  await click('#entry .primary');await free(87000);
  assert.deepEqual(sql("SELECT COUNT(*) FROM occurrences WHERE status='confirmed'"),[2]);
  console.log('PASS named reserves, overspend, historical rename, replacement, overdue and duplicate confirmations, charts');
  await go('/goals');await p.fill('#create-name','Bike');await p.fill('#create-amount','800');await p.fill('#create-deadline','2026-12-29');
  await click('[action="/goal"] button');assert.match(await p.innerText('.goal-pace'),/100 EGP \/ day.*700 EGP/);
  await p.locator('.contribution input[name=amount]').last().fill('100');
  assert.match(await p.locator('.contribution-preview').last().innerText(),/770 EGP/);await free(87000);
  await go('/alerts');assert.equal(await p.locator('#preferences :checked').count(),5);
  await p.fill('[name="levels[balance]"]','100');await submit('preferences');
  assert.equal(sql('SELECT DISTINCT kind FROM alerts').length,5);
  await submit('read');assert.equal(await p.locator('.bell span').count(),0);
  await p.uncheck('[name="enabled[daily]"]');await submit('preferences');
  await go('/');assert.doesNotMatch(await p.locator('.notice').allTextContents().then(t=>t.join(' ')),/Daily spending/);
  await click('.language');await p.waitForSelector('html[dir=rtl]');await shot('egyptian');
  for(const path of ['/','/alerts','/categories','/recurring','/entry','/settings','/goals','/plan','/reports','/transactions']){
   await go(path);await fits();assert.match(await p.innerText('h1'),/[\u0600-\u06ff]/);
   if(process.env.MASROFY_SCREENSHOTS)console.log(path,(await p.innerText('body')).split('\n').filter(x=>/[a-zA-Z]{2}/.test(x)).join(' | '));
  }
  assert.match(await p.innerText('.rows'),/Food/);
  assert.equal(await p.locator('.item[data-note="Food"] a').getAttribute('aria-label'),'عدّل Food');
  const arabicCsv=await (await p.request.get(base+'/reports?format=csv&month=2026-12-01')).body();
  assert.deepEqual([...arabicCsv.subarray(0,3)],[0xef,0xbb,0xbf]);
  assert.match(arabicCsv.toString(),/^\uFEFFالتاريخ,التصنيف,الوصف,المبلغ بالجنيه,من الاحتياطي\r\n/);
  for(const flag of ['أيوه','لأ']) assert(arabicCsv.toString().includes(','+flag+'\r\n'));
  await go('/plan');await p.fill('#opening','0');await click('#monthly-plan button.primary');
  await p.waitForSelector('.alert-danger');
  assert.doesNotMatch(await p.innerText('.alert-danger'),/[A-Za-z]{3}/);
  await p.goto(tour+'/index.html');assert.equal(await p.getAttribute('html','dir'),'rtl');
  for(const file of ['index','goals','transactions','plan','reports']){
   await p.goto(tour+'/'+file+'.html');await fits();
   assert.equal(await p.getAttribute('.language','lang'),'en');
   if(process.env.MASROFY_SCREENSHOTS)console.log(file,(await p.innerText('body')).split('\n').filter(x=>/[a-zA-Z]{2}/.test(x)).join(' | '));
  }
  assert.deepEqual(await p.locator('.goal .muted').evaluateAll(nodes=>nodes.map(n=>getComputedStyle(n).direction)),['ltr','ltr','ltr','ltr']);
  await click('.language');await p.waitForSelector('html[dir=ltr]');
  assert.equal(await p.getAttribute('.language','lang'),'ar');
  await go('/');await click('form.account button');await go('/login');await click('[action="/demo"] button');
  await go('/categories');assert.doesNotMatch(await p.innerText('main'),/Lab fees/);
  assert.equal((await post('/tools/rename',{...await form(tool('create-category')),id,name:'Other name'})).status(),404);
  sql("INSERT INTO users(name,email,password,is_demo,demo_activity) VALUES('Student','old@example.invalid','unused',0,'2000-01-01')");
  sql("UPDATE users SET demo_activity='2000-01-01' WHERE id=1");
  execFileSync('php',['artisan','masrofy:daily'],{stdio:'inherit'});
  assert.deepEqual(sql('SELECT id FROM users ORDER BY id'),[2,3]);assert.deepEqual(sql('SELECT id FROM schedules'),[]);
  assert.deepEqual(sql('PRAGMA foreign_key_check'),[]);assert.deepEqual(errors,[]);
  console.log('PASS deadline guidance, five alert controls, Arabic, isolation and expired demo cleanup');
 } catch(e){console.error(p.url(),(await p.innerText('body')).slice(0,450));throw e}
 finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
