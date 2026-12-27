// Pass the URL of a disposable, demo-enabled Laravel instance.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {randomUUID}=require('node:crypto');
const base=process.argv[2];
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));

(async()=>{
  const browser=await chromium.launch({channel:'chrome',headless:true});
  try {
    const p=await browser.newPage({viewport:{width:1280,height:820}});
    p.setDefaultTimeout(6000);
    const errors=[];
    p.on('pageerror',e=>errors.push(e.message));
    const go=async path=>assert.equal((await p.goto(base+path)).status(),200,path);
    const data=selector=>p.locator(selector).evaluate(f=>Object.fromEntries(new FormData(f)));
    const noAck=async()=>assert.equal(await p.locator('[name=ack]').count(),0);
    async function post(path,form){
      // Bypass browser validation to exercise the actual redirect and flashed errors.
      const res=await p.request.post(base+path,{form,headers:{Referer:p.url()},maxRedirects:0});
      assert.equal(res.status(),302,path);
      const url=new URL(res.headers().location,base);
      assert.equal(url.origin,base);
      await go(url.pathname+url.search);
    }
    async function unique(){
      assert(await p.evaluate(()=>{
        const ids=[...document.querySelectorAll('[id]')].map(el=>el.id);
        return ids.length===new Set(ids).size && [...document.querySelectorAll('input:not([type=hidden]),select,textarea')].every(el=>el.id);
      }));
    }
    async function linked(selector){
      const field=p.locator(selector);
      const id=await field.getAttribute('id');
      assert.equal(await field.getAttribute('aria-invalid'),'true');
      const link=p.locator('.alert-danger [href="#'+id+'"]');
      assert((await field.getAttribute('aria-describedby')).split(' ').includes(await link.getAttribute('id')));
      await link.click();
      assert(await field.evaluate(el=>document.activeElement===el));
    }
    async function ring(selector){
      // Enter keyboard modality before moving focus to the specific control.
      await p.keyboard.press('Tab');
      await p.focus(selector);
      await p.locator(selector).evaluate(el=>el.scrollIntoView({block:'center'}));
      const visible=await p.locator(selector).evaluate(el=>{
        const style=getComputedStyle(el), r=el.getBoundingClientRect();
        const gap=parseFloat(style.outlineWidth)+parseFloat(style.outlineOffset);
        const box=el.closest('dialog,.panel,.table-responsive')?.getBoundingClientRect();
        return el.matches(':focus-visible') && style.outlineStyle==='solid' && gap>=5 &&
          r.top>=gap && r.bottom<=innerHeight-gap && (!box || (r.top>=box.top+gap &&
          r.bottom<=box.bottom-gap && r.left>=box.left+gap && r.right<=box.right-gap));
      });
      assert(visible,'Visible ring on '+selector);
    }
    async function contrast(){
      for(const selector of ['#amount','#kind','form.stack button','form.stack a']){
        await ring(selector);
        const ratios=await p.locator(selector).evaluate(el=>{
          const lum=rgb=>rgb.match(/\d+/g).slice(0,3).map(x=>x/255)
            .map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4)
            .reduce((sum,x,i)=>sum+x*[.2126,.7152,.0722][i],0);
          const ratio=(x,y)=>(Math.max(x,y)+.05)/(Math.min(x,y)+.05);
          const panel=lum(getComputedStyle(el.closest('.panel')).backgroundColor);
          const bg=lum(getComputedStyle(document.body).backgroundColor);
          const min=color=>Math.min(ratio(lum(color),panel),ratio(lum(color),bg));
          const style=getComputedStyle(el);
          return {focus:min(style.outlineColor),border:el.matches('input,select')?min(style.borderColor):null,
            danger:ratio(lum(getComputedStyle(document.querySelector('.text-danger')).color),panel)};
        });
        assert(ratios.focus>=3 && (ratios.border===null || ratios.border>=3) && ratios.danger>=4.5,JSON.stringify(ratios));
        if(selector==='#amount') console.log('Contrast (minimum focus/border, panel delete)',ratios);
      }
    }

    await go('/register');
    await unique();
    const password=randomUUID();
    await post('/register',{...await data('form.stack'),name:'Demo',email:randomUUID()+'@example.invalid',
      password,password_confirmation:randomUUID()});
    await linked('#password_confirmation');
    for(const field of ['#password','#password_confirmation']) assert.equal(await p.inputValue(field),'');
    await go('/login');
    await post('/login',{...await data('form.stack'),email:randomUUID()+'@example.invalid',password});
    await linked('#email');
    assert.match(await p.innerText('.alert-danger'),/Email or password is incorrect/);
    assert.equal(await p.inputValue('#password'),'');
    await p.click('[action="/demo"] button');
    assert.match(await p.innerText('.hero'),/1,200 EGP/);
    assert.match(await p.innerText('.hero'),/10 days left/);
    await go('/plan');
    await unique();
    await post('/plan',{...await data('form.stack'),opening:'-1'});
    await linked('#opening');
    assert.match(await p.getAttribute('#opening','aria-describedby'),/opening-hint/);
    console.log('PASS auth recovery, password clearing and plan hint');

    await go('/entry');
    await unique();
    const tx=await data('#entry');
    for(const invalid of [{amount:'0'},{amount:'-1'},{amount:'1300',version:'stale'}]){
      await post('/entry',{...tx,...invalid});
      await noAck();
      if(invalid.version) {
        assert.match(await p.innerText('.alert-danger'),/balance changed/);
        assert.equal((await data('#entry')).version,tx.version);
      } else await linked('#amount');
      assert.notEqual((await data('#entry')).key,tx.key);
    }
    await post('/entry',{...tx,amount:'10',category:'999999'});
    await linked('#kind');
    await noAck();
    for(const change of [
      ()=>p.fill('#amount','1301'),()=>p.selectOption('#kind','2'),
      ()=>p.fill('#date','2026-12-21'),()=>p.check('#use-reserve'),()=>p.fill('#note','Updated')
    ]){
      await post('/entry',{...tx,amount:'1300.25'});
      assert.match(await p.innerText('.alert-danger'),/Total shortfall of EGP 100\.25\. Reserve shortfall of EGP 100\.25/);
      await linked('#shortfall');
      await p.check('#shortfall');
      await change();
      assert.equal(await p.isChecked('#shortfall'),false);
      assert.equal((await data('#entry')).ack,undefined);
      assert.equal((await data('#entry')).review,undefined);
    }
    console.log('PASS entry rollback, stale version, validation and five acknowledgement resets');

    await go('/');
    await p.click('[data-open]');
    await unique();
    await ring('#preview-amount');
    assert.match(await p.innerText('#preview'),/ordinary expense without using your reserve/);
    await p.fill('#preview-amount','1600');
    await p.fill('#preview-note','Books for class');
    await p.selectOption('#preview-category','2');
    await noAck();
    for(const text of ['Total shortfall','Reserve shortfall','Cash shortfall']) assert((await p.innerText('.result')).includes(text));
    const buy=await data('#calculator');
    for(const invalid of [{amount:'0'},{version:'stale'},{}]){
      if(invalid.amount || invalid.version) await post('/entry',{...buy,...invalid});
      else await p.click('#calculator .primary');
      await p.waitForSelector('#preview[open] .alert-danger');
      const retry=await data('#calculator');
      assert.equal(retry.amount,invalid.amount??buy.amount);
      assert.equal(retry.note,buy.note);
      assert.equal(retry.category,buy.category);
      assert.notEqual(retry.key,buy.key);
      assert.equal(retry.version,tx.version);
      if(invalid.amount){await noAck();await linked('#preview-amount')}
      else if(invalid.version){
        await noAck();
        assert.match(await p.innerText('#preview .alert-danger:focus'),/balance changed/);
      }
      else {
        assert.match(await p.innerText('#preview .alert-danger'),/Total shortfall of EGP 400\. Reserve shortfall of EGP 300\. Cash shortfall of EGP 100/);
        await linked('#preview-shortfall');
        await p.check('#preview-shortfall');
      }
    }
    await p.keyboard.press('Escape');
    await p.waitForSelector('#preview',{state:'hidden'});
    await p.click('[data-open]');
    await p.fill('#preview-amount','1300');
    assert.equal(await p.inputValue('#preview-note'),'');
    assert.equal(await p.locator('.alert-danger').count(),0);
    await noAck();
    assert.doesNotMatch(await p.innerText('.result'),/Cash shortfall/);
    await p.click('#calculator [data-close]');
    console.log('PASS calculator rejection, exact breakdown, recovery and clean reopen');

    await go('/entry');
    await post('/entry',{...await data('#entry'),amount:'180',reserve:'1',note:'Bus'});
    await p.getByLabel('Edit Bus',{exact:true}).click();
    assert.match(await p.innerText('#reserve-hint'),/EGP 300 remains/);
    assert.match(await p.innerText('.panel:last-child'),/120 EGP/);
    await p.uncheck('#use-reserve');
    assert.equal((await data('#entry')).reserve,'0');
    await post('/entry',{...await data('#entry'),amount:'0'});
    assert.equal(await p.isChecked('#use-reserve'),false);
    await go('/entry');
    assert.match(await p.innerText('#reserve-hint'),/EGP 120 remains/);
    await post('/entry',{...await data('#entry'),amount:'150',reserve:'1',note:'Train'});
    await go('/entry');
    assert.match(await p.innerText('#reserve-hint'),/EGP 0 left.*used up.*full amount/);
    assert(await p.isEnabled('#use-reserve'));
    assert.match(await p.innerText('.panel:last-child'),/1,170 EGP/);
    await p.check('#use-reserve');
    await p.selectOption('#kind',{label:'Income · Gift'});
    assert(await p.isHidden('#reserve'));
    assert.equal((await data('#entry')).reserve,'0');
    await post('/entry',{...await data('#entry'),amount:'1',reserve:'1'});
    await noAck();
    await linked('#kind');
    console.log('PASS partial and depleted reserves, excess, income and unchecked edit recovery');

    await go('/plan');
    await post('/plan',{...await data('form.stack'),label:'W'.repeat(40)});
    await go('/transactions');
    await p.getByLabel('Edit Bus',{exact:true}).click();
    assert.match(await p.innerText('#reserve-hint'),/EGP 150 remains/);
    const theme=p.getByRole('button',{name:'Dark mode'});
    for(const mode of ['light','dark']){
      if(mode==='dark'){
        await theme.click();
        await p.evaluate(()=>Promise.all(document.getAnimations().map(a=>a.finished)));
      }
      await p.evaluate(()=>document.fonts.ready);
      for(const width of [360,900,1280]){
        await p.setViewportSize({width,height:820});
        assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth &&
          ['#reserve','#reserve .check','#reserve .check span'].every(selector=>{
            const el=document.querySelector(selector);
            return el.scrollWidth<=el.clientWidth+1;
          })),mode+' reserve '+width);
      }
      await contrast();
    }
    await go('/');
    await p.click('[data-open]');
    await p.setViewportSize({width:360,height:520});
    await ring('#preview-note');
    await ring('#calculator .primary');
    await p.keyboard.press('Escape');
    console.log('PASS reserve headroom after overspend, long labels, contrast and dialog focus');

    await go('/goals');
    const contribution='.goalpanel:first-child > [action="/save"]';
    const correction='.goalpanel:first-child details form';
    const clean=async selector=>{
      await unique();
      assert.equal(await p.locator('[aria-invalid=true]').count(),1);
      assert.equal(await p.inputValue('.goalpanel:nth-child(2) [name=amount]'),'');
      assert.equal(await p.inputValue(selector),'0');
      await linked(selector);
    };
    await post('/goal',{...await data('#create form'),amount:'0',name:'Camera'});
    await clean('#create-amount');
    assert.equal(await p.inputValue('#create-name'),'Camera');
    await post('/save',{...await data(contribution),amount:'0'});
    await clean(contribution+' [name=amount]');
    assert.equal(await p.inputValue('#create-name'),'');
    assert.equal(await p.inputValue('#create-amount'),'');
    for(const amount of ['20','30']) await post('/save',{...await data(contribution),amount});
    await post('/save',{...await data(correction+' >> nth=0'),amount:'0'});
    assert.equal(await p.locator('details[open]').count(),1);
    await p.click('details[open] summary');
    const bad=correction+' [aria-invalid=true]';
    await clean(bad);
    assert.equal(await p.locator(correction+' [name=amount]').nth(1).inputValue(),'20.00');
    assert.equal(await p.inputValue(contribution+' [name=amount]'),'');
    await ring(bad);
    console.log('PASS isolated new goal, contribution, correction, details and focus recovery');

    await go('/entry');
    await post('/entry',{...await data('#entry'),amount:'1300',note:'Confirmed'});
    await post('/entry',{...await data('#entry'),ack:'1'});
    await p.getByLabel('Edit Confirmed',{exact:true}).click();
    await post('/entry',{...await data('#entry'),amount:'1299'});
    assert.equal(new URL(p.url()).pathname,'/transactions');
    await noAck();
    assert.deepEqual(errors,[]);
    console.log('PASS reviewed shortfall and improving negative balance');
  } finally {await browser.close()}
})();
