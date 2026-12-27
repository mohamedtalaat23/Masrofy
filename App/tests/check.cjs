// Run against a local demo database. Each demo uses a new, isolated fictional account.
const {chromium}=require('playwright'),assert=require('node:assert/strict'),{randomUUID}=require('node:crypto');
const verifyRegistration=require('./verify-registration.cjs');
const host=process.argv[2]||'http://127.0.0.1:8787';
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(host));
(async()=>{
const b=await chromium.launch({channel:'chrome',headless:true});
const errors=[];
let p, deniedEntry;
try{
async function page(){
 const tab=await b.newPage();tab.setDefaultTimeout(9000);
 tab.on('pageerror',error=>errors.push(error.message));
 tab.on('console',message=>{
  if(message.type()!=='error') return;
  // Chrome reports T1's deliberate 404 as a resource error.
  if(message.location().url===deniedEntry && message.text().startsWith('Failed to load resource: the server responded with a status of 404')) return;
  errors.push(message.location().url.split('?')[0]+' '+message.text());
 });
 tab.on('response',response=>{
  if(response.url().startsWith(host+'/assets/') && response.status()>=400) errors.push(response.status()+' '+response.url());
 });
 await tab.goto(host+'/login');return tab;
}
async function demo(){
 p=await page();await p.locator('[action="/demo"] button').click();await check('1,200 EGP');
}
const go=url=>p.goto(host+url);
const body=()=>p.locator('body').innerText();
async function check(t){assert((await body()).includes(t),'Missing '+t)}
const ok=n=>console.log('PASS',n);
const data=async selector=>p.locator(selector).evaluate(f=>Object.fromEntries(new FormData(f)));
const send=async(path,form,status=302)=>{
 const res=await p.request.post(host+path,{form,maxRedirects:0,headers:{Referer:p.url()}});
 assert.equal(res.status(),status,path);return res.headers().location
};
const preview=async amount=>{
 await p.locator('[data-open]').click();await p.locator('#calculator input[name="amount"]').fill(amount);
 return data('#calculator');
};
await demo();
const owner=p;
await go('/transactions');const url=await p.locator('a[href*="?id"]').first().getAttribute('href');
await go(url);const foreign=await data('form.stack');
await go('/goals');const fg=await data('form[action="/save"] >> nth=0');
await demo();
deniedEntry=host+url;
assert.equal((await go(url)).status(),404);
await check('This record is unavailable.');
assert.equal(await p.locator('main a.primary').getAttribute('href'),'/');
await go('/entry');let tx=await data('form.stack');
await send('/entry',{...tx,id:foreign.id,amount:'85'},404);
await send('/delete',{...tx,id:foreign.id},404);ok('T1 private records');
await go('/plan');const plan=await data('form.stack');
await send('/plan',plan);await send('/plan',plan);
await go('/reports');assert.equal(await p.locator('select option').count(),2);ok('T2 unique monthly plan');
await go('/');await check('120 EGP / day');let buy=await preview('300');
await check('900 EGP');await check('100 EGP');ok('T3 preview');
await p.locator('button[data-close]').last().click();await go('/transactions');assert.equal(await p.locator('.item').count(),6);
await send('/entry',buy);await send('/entry',buy);await go('/transactions');assert.equal(await p.locator('.item').count(),7);
await go('/');await check('900 EGP');ok('T4 cancel and replay');
await demo();await go('/entry');tx=await data('form.stack');
await send('/entry',{...tx,category:'2',amount:'100',reserve:'1',note:'Bus'});
await go('/');await check('1,400 EGP');await check('200 EGP');await check('1,200 EGP');
await go('/transactions');await p.getByLabel('Edit Bus',{exact:true}).click();
await send('/delete',await data('.remove'));await go('/');await check('1,500 EGP');await check('300 EGP');ok('T5 transport');
await preview('1300');await check('Reserve shortfall');await check('100 EGP');assert(!(await body()).includes('Cash shortfall'));ok('T6 reserve warning');
await p.locator('#calculator').evaluate(f=>{f.dataset.days=1;f.amount.dispatchEvent(new Event('input'))});await check('Last day of the month');ok('T7 last day preview');
await go('/entry');tx=await data('form.stack');
for(const f of [{amount:'0'},{amount:'-1'},{amount:'3.555'},{amount:'50',date:'2026-12-31'}]){
 await send('/entry',{...tx,...f});await go('/entry');assert(await p.locator('.alert-danger').count());
}
await go('/transactions');assert.equal(await p.locator('.item').count(),6);ok('T8 validation');
await p.getByLabel('Edit Campus lunch').click();await send('/entry',{...await data('form.stack'),amount:'100'});
await go('/reports');await check('1,015 EGP');await go('/reports?month=2026-11-01');await check('No expenses');ok('T9 edits and month isolation');
await go('/');const stale=await preview('200');await send('/entry',stale);await send('/entry',{...stale,key:randomUUID()});await go('/');await check('balance changed');ok('T10 stale form');
p=owner;await go('/goals');let gift={...await data('form[action="/save"] >> nth=0'),amount:'200'};
await send('/save',gift);await go('/goals');await check('24%');await check('60%');await check('100 EGP');await go('/reports');await check('1,000 EGP');await check('-200 EGP');ok('T11 integrated savings');
await go('/goals');await send('/goal',{...await data('#create form'),name:'Books',amount:'100'});await go('/goals');
const small={...await data('form.inline >> nth=-1'),amount:'120'};
await send('/save',small);await go('/goals');await check('up to EGP 100');await send('/save',{...small,amount:'100'});await go('/goals');await check('Complete');ok('T12 target cap');
await go('/reports?month=2026-11-01');await check('3,400 EGP');await go('/reports');await check('-300 EGP');ok('T13 previous savings excluded');
await send('/save',gift);await go('/goals');await check('24%');
await demo();let local=await data('#calculator');await send('/save',{...gift,_token:local._token,key:randomUUID()},404);ok('T14 repeat and foreign goal');
p=owner;await go('/goals');let change=await data('.goalpanel:first-child details form >> nth=0');
await send('/save',{...change,amount:'100'});await go('/goals');await check('22%');await check('1,000 EGP');ok('T15 correction with second EGP 100 goal');
p=await page();await go('/register');
const email=randomUUID()+'@example.invalid',password=randomUUID();
await p.fill('[name=name]','Test Person');await p.fill('[name=email]',email);
await p.fill('[name=password]',password);await p.fill('[name=password_confirmation]',password);
await p.locator('form.stack button').click();await verifyRegistration(p,host,email);await p.fill('[name=opening]','1500');await p.locator('#monthly-plan .primary').click();
await check('1,500 EGP');await p.locator('form.account button').click();
await p.fill('[name=email]',email);await p.fill('[name=password]',password);await p.locator('form.stack button').click();await check('Test');ok('Registration, setup, sign out and sign in');
assert.deepEqual(errors,[]);
} finally{await b.close()}
})().catch(error=>{console.error(error);process.exitCode=1});
