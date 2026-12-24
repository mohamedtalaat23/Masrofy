// Regression checks for the pre-push audit. This test writes only to a fresh SQLite fixture.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const {randomUUID} = require('node:crypto');

const base = process.argv[2], db = process.env.MASROFY_BATCH4_DB;
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
assert(db && db === process.env.DB_DATABASE && process.env.DB_CONNECTION === 'sqlite');
const sql = (query, ...params) => JSON.parse(execFileSync('php', ['-r',
  '$db=new PDO("sqlite:".$argv[1]);$db->exec("PRAGMA foreign_keys=ON");$s=$db->prepare($argv[2]);$s->execute(array_slice($argv,3));echo json_encode($s->fetchAll(PDO::FETCH_COLUMN));',
  db, query, ...params.map(String)], {encoding:'utf8'}));
assert.deepEqual(sql('SELECT id FROM users'), []);

(async () => {
  const browser = await chromium.launch({channel:'chrome',headless:true});
  const p = await browser.newPage({viewport:{width:360,height:820}});
  const errors = [];
  p.on('pageerror', error => errors.push(error.message));
  p.setDefaultTimeout(9000);
  const go = async path => assert.equal((await p.goto(base + path)).status(), 200, path);
  const form = selector => p.locator(selector).first().evaluate(f => Object.fromEntries(new FormData(f)));
  const post = async (path, data) =>
    p.request.post(base + path, {form:data,maxRedirects:0,headers:{Referer:p.url()}});
  const reloadPlan = async data => {
    assert.equal((await post('/plan', data)).status(),302);
    await go('/plan');
    assert(await p.isVisible('.alert-danger'));
  };
  const free = async expected => {
    await go('/');
    assert.equal(await p.getAttribute('#calculator','data-free'),String(expected));
  };
  const scheduleForm = 'form[action="/tools/schedule"]';
  const reviewLinks = 'a[href*="occurrence="]';
  try {
    await go('/login');
    await p.click('[action="/demo"] button');
    await p.waitForURL(base+'/');
    await go('/recurring');
    const schedule = {...await form(scheduleForm),amount:'25',category:'2',frequency:'daily',note:'Audit fare'};
    assert.match(schedule.key,/^[a-f0-9-]{36}$/);
    const repeated = await Promise.all([post('/tools/schedule',schedule),post('/tools/schedule',schedule)]);
    assert.deepEqual(repeated.map(response=>response.status()),[302,302]);
    await go('/recurring');
    assert.deepEqual(sql('SELECT COUNT(*) FROM schedules'),[1]);
    assert.equal(await p.locator(reviewLinks).count(),1);
    assert.equal((await post('/tools/stop',await form('form[action="/tools/stop"]'))).status(),302);
    assert.equal((await post('/tools/schedule',{...schedule,key:schedule.key.toUpperCase()})).status(),302);
    await go('/recurring');
    assert.deepEqual(sql('SELECT COUNT(*) FROM schedules WHERE next_due IS NULL'),[1]);
    // A different token preserves the ability to create two intentionally identical schedules.
    assert.equal((await post('/tools/schedule',{...schedule,key:randomUUID()})).status(),302);
    await go('/recurring');
    assert.equal(await p.locator(reviewLinks).count(),2);
    assert.deepEqual(sql('SELECT COUNT(*) FROM schedules'),[2]);
    console.log('PASS repeated schedule creation, replay after stopping and distinct intentional schedules');

    await go('/plan');
    await p.click('#add-slot');
    await p.fill('.extra-slot input[maxlength]','Study');
    await p.fill('.extra-slot input[type=number]','200');
    await p.click('#monthly-plan .primary');
    await free(100000);
    await go('/plan');
    const original = await form('#monthly-plan');
    const field = Object.keys(original).find(k=>k.startsWith('slots[') && k.endsWith('[name]'));
    const amount = field.replace('[name]','[amount]');
    const badName = {...original,[field+'[]']:'nested'};
    delete badName[field];
    await reloadPlan(badName);
    assert.equal(await p.inputValue('.extra-slot input[maxlength]'),'Study');
    assert.equal(await p.inputValue('.extra-slot input[type=number]'),'200.00');
    const badAmount = {...original,[amount+'[]']:'nested'};
    delete badAmount[amount];
    await reloadPlan(badAmount);
    assert.equal(await p.inputValue('.extra-slot input[type=number]'),'200.00');
    const badRoot = {...original,slots:'invalid'};
    delete badRoot[field];delete badRoot[amount];
    await reloadPlan(badRoot);
    assert.equal(await p.inputValue('.extra-slot input[maxlength]'),'Study');
    const badPrimary = {...original,'reserve[]':'nested'};
    delete badPrimary.reserve;
    await reloadPlan(badPrimary);
    assert.equal(await p.inputValue('#reserve'),'300.00');
    await free(100000);
    console.log('PASS malformed names, amounts, reserve collections and primary values recover without a server error or budget change');

    // Simulate a demo session created before the explicit is_demo marker existed.
    sql("UPDATE users SET is_demo=0,legacy_demo_day=NULL,demo_activity='2000-01-01' WHERE id=1");
    await go('/');
    assert.match(await p.innerText('.heading .eyebrow'),/22 December 2026/);
    assert.deepEqual(sql('SELECT legacy_demo_day FROM users WHERE id=1'),['2026-12-22']);
    for(const path of ['/recurring','/settings','/alerts','/plan','/reports']){
      await go(path);
      assert.match(await p.innerText('.heading .eyebrow'),/22 December 2026/,path);
    }
    sql("INSERT INTO occurrences(schedule_id,due,status) VALUES(2,'2026-12-23','pending')");
    const futureId=sql("SELECT id FROM occurrences WHERE schedule_id=2 AND due='2026-12-23'")[0];
    await go('/recurring');
    assert.equal(await p.locator(reviewLinks).count(),2);
    assert.equal((await p.request.get(base+'/entry?occurrence='+futureId,{maxRedirects:0})).status(),404);
    execFileSync('php',['artisan','masrofy:daily'],{stdio:'inherit'});
    assert.deepEqual(sql('SELECT id FROM users'),[1]);
    assert.deepEqual(sql('SELECT next_due FROM schedules WHERE id=2'),['2026-12-23']);
    assert.deepEqual(sql('SELECT DISTINCT day FROM guides'),['2026-12-22']);
    assert.deepEqual(sql("SELECT status FROM occurrences WHERE id=?",futureId),['pending']);
    console.log('PASS shared legacy demo date across web and scheduler, future occurrence protection, and cleanup isolation');

    const deleteContribution = async () => {
      await go('/goals');
      await p.locator('.contribution input[name=amount]').first().fill('25');
      await p.locator('.contribution button').first().click();
      await p.waitForURL(base+'/goals');
      const href=await p.locator('a[href*="&gift="]').first().getAttribute('href');
      await go(href);
      const selector='form[action="/remove-contribution"]';
      await p.check(selector+' [name=confirm]');
      await p.click(selector+' button');
      await p.waitForURL(base+'/goals');
      return p.locator('.alert-success').innerText();
    };
    assert.match(await deleteContribution(),/Contribution removed\. EGP 25 returned to this month/);
    await p.click('.language');
    await p.waitForSelector('html[dir=rtl]');
    assert.match(await deleteContribution(),/مسحنا مبلغ التحويش ورجّعنا 25 جنيه لميزانية الشهر ده\./);
    const translated = await p.evaluate(() => [
      window.masrofyText('May. Trip · Food moved to the archive.'),
      window.masrofyText('May. Trip · Food restored to your goals.'),
      window.masrofyText('The selected category is invalid.'),
      window.masrofyText('Enter a positive target of at least EGP 300.'),
      window.masrofyText('You can set aside up to EGP 50.25 for this entry.'),
      window.masrofyText('Saving this plan would leave you short. Total shortfall of EGP 10. Review and confirm to continue.')
    ]);
    assert.deepEqual(translated.slice(0,2),['May. Trip · Food اتنقل للأرشيف.','May. Trip · Food رجع لأهدافك.']);
    for(const message of translated.slice(2)) assert.doesNotMatch(message,/[A-Za-z]{2}/,message);
    await free(100000);
    assert.deepEqual(errors,[]);
    console.log('PASS English and Egyptian Arabic contribution feedback, dynamic amounts, validation and names');

    // Tokens are scoped to the student. Identical keys for another student must not return the first schedule.
    const other = await browser.newPage();
    await other.goto(base+'/login');
    await other.click('[action="/demo"] button');
    await other.waitForURL(base+'/');
    await other.goto(base+'/recurring');
    const otherForm=await other.locator(scheduleForm).evaluate(f=>Object.fromEntries(new FormData(f)));
    const result=await other.request.post(base+'/tools/schedule',{form:{...otherForm,key:schedule.key,amount:'25',category:'2',frequency:'daily'},maxRedirects:0,headers:{Referer:other.url()}});
    assert.equal(result.status(),302);
    assert.deepEqual(sql('SELECT COUNT(*) FROM schedules WHERE submission_key=?',schedule.key),[2]);
    assert.deepEqual(sql('PRAGMA foreign_key_check'),[]);
    console.log('PASS schedule token ownership and database references');
  } catch(error) {
    console.error(p.url(),(await p.innerText('body')).slice(0,500));
    throw error;
  } finally {
    await browser.close();
  }
})().catch(error=>{console.error(error);process.exitCode=1});
