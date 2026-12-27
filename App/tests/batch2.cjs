// Run against an isolated, demo-enabled localhost database.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {randomUUID}=require('node:crypto');
const verifyRegistration=require('./verify-registration.cjs');
const base=process.argv[2];
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));

(async()=>{
  const browser=await chromium.launch({channel:'chrome',headless:true});
  try {
    const p=await browser.newPage({viewport:{width:360,height:520}});
    p.setDefaultTimeout(6000);
    const errors=[];
    p.on('pageerror',err=>errors.push(err.message));
    const go=async path=>{
      assert.equal((await p.goto(base+path)).status(),200,path);
      await p.evaluate(()=>document.fonts.ready);
    };
    const size=(width,height=820)=>p.setViewportSize({width,height});
    const active=selector=>p.evaluate(s=>document.activeElement.matches(s),selector);
    const tab=async selector=>{
      await p.keyboard.press('Tab');
      assert(await active(selector),'Tab to '+selector);
    };
    const theme=async dark=>{
      if(await p.getAttribute('.theme-toggle','aria-pressed')!==String(dark)) await p.click('.theme-toggle');
      await p.evaluate(()=>Promise.allSettled(document.getAnimations().map(a=>a.finished)));
      assert.equal(await p.getAttribute('html','data-bs-theme'),dark?'dark':'light');
    };
    async function targets(selectors){
      await p.waitForLoadState('load');
      await p.evaluate(()=>document.fonts.ready);
      const sizes=await p.evaluate(list=>list.map(selector=>{
        const el=document.querySelector(selector);
        const {width,height}=el.getBoundingClientRect();
        return [selector,width,height];
      }),selectors);
      for(const [s,w,h] of sizes) assert(w>=24 && h>=24,s+' '+w+'x'+h);
      console.log('Targets',sizes.map(([s,w,h])=>s+' '+Math.round(w)+'x'+Math.round(h)).join(', '));
    }
    async function header(width){
      await size(width);
      const compact=width<=950;
      await p.waitForFunction(s=>document.querySelector('.top').lastElementChild.matches(s),compact?'nav':'.account');
      const account=['.theme-toggle','.language','.bell','.avatar','form.account button'];
      const links=[1,2,3,4,5].map(n=>'nav a:nth-child('+n+')');
      await p.focus('.brand');
      for(const selector of (compact?[...account,...links]:[...links,...account])) await tab(selector);
      const sane=await p.evaluate(()=>{
        const els=[...document.querySelectorAll('.top .brand,.top button,nav a')];
        return els.every((el,i)=>{
          const r=el.getBoundingClientRect();
          if(el.scrollWidth>el.clientWidth+1 || r.width<24 || r.height<24 || r.right>innerWidth) return false;
          if(!i) return true;
          const prev=els[i-1].getBoundingClientRect();
          return r.top>=prev.bottom || (r.left>=prev.right && r.bottom>prev.top);
        });
      });
      assert(sane,'Visual reading order at '+width);
    }
    async function progress(){
      const ratios=await p.evaluate(()=>{
        const lum=el=>getComputedStyle(el).backgroundColor.match(/\d+/g).slice(0,3)
          .map(x=>x/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4)
          .reduce((sum,x,i)=>sum+x*[.2126,.7152,.0722][i],0);
        return [...document.querySelectorAll('.track')].map(track=>{
          const x=lum(track),y=lum(track.firstElementChild);
          return (Math.max(x,y)+.05)/(Math.min(x,y)+.05);
        });
      });
      assert(ratios.length>=2 && ratios.every(r=>r>=3),JSON.stringify(ratios));
      console.log('Progress contrast',ratios.map(r=>r.toFixed(2)));
    }
    async function controls(){
      await p.focus('#amount');
      const ratios=await p.evaluate(()=>{
        const input=getComputedStyle(document.querySelector('#amount'));
        const panel=getComputedStyle(document.querySelector('.panel')).backgroundColor;
        const lum=color=>color.match(/\d+/g).slice(0,3).map(x=>x/255)
          .map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4)
          .reduce((sum,x,i)=>sum+x*[.2126,.7152,.0722][i],0);
        const ratio=c=>(Math.max(lum(panel),lum(c))+.05)/(Math.min(lum(panel),lum(c))+.05);
        return [ratio(input.borderColor),ratio(input.outlineColor),ratio(getComputedStyle(document.querySelector('.text-danger')).color)];
      });
      assert(ratios[0]>=3 && ratios[1]>=3 && ratios[2]>=4.5,JSON.stringify(ratios));
    }
    async function aligned(selector){
      const right=await p.locator(selector).evaluateAll(els=>els.map(e=>e.getBoundingClientRect().right));
      assert(right.length>1 && Math.max(...right)-Math.min(...right)<1,selector);
    }
    async function enlargedText(width,selectors){
      await size(width);
      const style=await p.addStyleTag({content:'html {font-size:200%}'});
      await p.evaluate(()=>document.fonts.ready);
      for(const selector of selectors){
        const visible=await p.locator(selector).evaluateAll(els=>els.length>0 && els.every(el=>{
          const box=el.getBoundingClientRect();
          return box.left>=-1 && box.right<=innerWidth+1 && el.scrollWidth<=el.clientWidth+1;
        }));
        assert(visible,'Clipped '+selector+' at '+width+'px and 200% text');
      }
      assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Page overflow at '+width);
      await style.evaluate(el=>el.remove());
    }
    async function dialogCycle(){
      for(const key of ['Tab','Shift+Tab']){
        for(let i=0;i<12;i++){
          await p.keyboard.press(key);
          assert(await p.evaluate(()=>document.hasFocus() && document.querySelector('#preview').contains(document.activeElement)),key);
        }
      }
    }
    async function reachable(selector){
      const el=p.locator(selector);
      await el.evaluate(e=>e.scrollIntoView({block:'center'}));
      assert(await el.evaluate(e=>{
        const r=e.getBoundingClientRect(),box=e.closest('dialog').getBoundingClientRect();
        return r.top>=box.top && r.bottom<=box.bottom && r.bottom<=innerHeight &&
          r.left>=box.left && r.right<=box.right && e.scrollWidth<=e.clientWidth+1;
      }),selector);
    }
    await go('/login');
    await tab('.skip');
    await p.keyboard.press('Enter');
    assert(await active('main#main'));
    await p.click('[action="/demo"] button');
    await go('/');
    await tab('.skip');
    await p.keyboard.press('Enter');
    assert(await active('main#main'));
    await targets(['.theme-toggle','form.account button','nav a','[data-open]']);
    for(const s of ['nav a','.stat','.stat small','.item small','.sub']){
      assert(await p.locator(s).first().evaluate(e=>parseFloat(getComputedStyle(e).fontSize)>=12),s);
    }
    await progress();
    await theme(true);
    await progress();
    for(const colorScheme of ['light','dark']){
      await theme(colorScheme==='dark');
      await p.emulateMedia({forcedColors:'active',colorScheme,reducedMotion:'reduce'});
      assert(await p.locator('nav [aria-current]').evaluate(link=>{
        const other=document.querySelector('nav a:not([aria-current])');
        return getComputedStyle(link).color===getComputedStyle(other).color &&
          getComputedStyle(link,'::after').backgroundColor!==getComputedStyle(link.parentElement).backgroundColor;
      }),'Forced colors preserve link text and distinguish the active destination in '+colorScheme);
    }
    await p.emulateMedia({forcedColors:'none',colorScheme:'light',reducedMotion:'no-preference'});
    await theme(false);
    await enlargedText(320,['.stat','.stat>div','.stat strong','.item small']);
    for(const width of [360,851,900,950,951,1280,360]) await header(width);
    console.log('PASS skip links, label sizes, header positions and tab order');

    await size(360,520);
    await p.click('[data-open]');
    await targets(['[aria-label="Close"]','#calculator [data-close]']);
    for(const [input,shown] of [['','1,200'],['1074.50','125.50'],['1074.95','125.05'],['1325.5','-125.50'],['1325.05','-125.05'],['2400','-1,200']]){
      await p.fill('#preview-amount',input);
      assert.equal(await p.locator('.result b').first().innerText(),shown+' EGP');
    }
    assert.equal(await p.locator('.result b').first().evaluate(el=>getComputedStyle(el).fontVariantNumeric),'tabular-nums');
    await dialogCycle();
    await p.fill('#preview-note','Keep this');
    const key=await p.inputValue('#calculator [name=key]');
    await p.click('#calculator .primary');
    await p.waitForSelector('#preview[open] .alert-danger');
    assert.equal(await p.inputValue('#preview-amount'),'2400');
    assert.equal(await p.inputValue('#preview-note'),'Keep this');
    assert.notEqual(await p.inputValue('#calculator [name=key]'),key);
    for(const s of ['#preview .alert','#preview-amount','#preview-category','#preview-note','.result','#preview-shortfall','#calculator .actions']) await reachable(s);
    await dialogCycle();
    for(const close of ['Escape','[aria-label="Close"]','#calculator [data-close]']){
      if(close==='Escape') await p.keyboard.press('Escape');
      else await p.click(close);
      await p.waitForSelector('#preview',{state:'hidden'});
      assert(await active('[data-open]'),close);
      await p.click('[data-open]');
      assert.equal(await p.inputValue('#preview-amount'),'');
      assert.equal(await p.inputValue('#preview-note'),'');
      assert.equal(await p.locator('#preview .alert,#preview-shortfall').count(),0);
    }
    await p.keyboard.press('Escape');
    console.log('PASS precision, signed amounts, modal containment, return and short-screen recovery');

    await go('/transactions');
    await targets(['.item a']);
    await aligned('.item .amount b');
    await p.selectOption('#filter',{label:'Gift'});
    assert.equal(await p.locator('.item:visible').count(),0);
    await p.focus('#filter');
    await tab('#history-kind');
    assert(await p.isHidden('#reset-history-filters'),'offer a single clear action when no rows match');
    if (await p.isVisible('#extra-history')) await p.focus('#history-max');
    await tab('#clear-filter');
    await p.keyboard.press('Enter');
    assert(await active('#filter'));
    assert.equal(await p.inputValue('#filter'),'');
    assert.equal(await p.locator('.item:visible').count(),6);
    await p.getByLabel('Edit Campus lunch').click();
    await targets(['#reserve label','#use-reserve','.remove button']);
    await controls();
    await theme(true);
    await controls();
    await theme(false);
    const editUrl=p.url();
    let confirmation,deleted=false;
    p.once('dialog',d=>{confirmation=d.type();return d.dismiss()});
    p.on('request',r=>{if(r.url()===base+'/delete') deleted=true});
    await p.click('.remove button');
    assert.equal(confirmation,'confirm');
    assert(await active('.remove button'));
    assert.equal(p.url(),editUrl);
    await go('/transactions');
    assert.equal(await p.getByLabel('Edit Campus lunch').count(),1);
    assert(!deleted);
    await go('/goals');
    await targets(['summary']);
    await p.locator('summary').first().click();
    assert.equal(await p.locator('details[open] .line b').first().evaluate(e=>getComputedStyle(e).fontVariantNumeric),'tabular-nums');
    await go('/reports');
    await aligned('.line b');
    await aligned('td.text-end');
    // A one-piastre previous balance can produce a very long percentage.
    await p.locator('[data-metric=free] [role=cell]:last-child bdi').evaluate(el=>el.textContent='+999999999800%');
    await enlargedText(1024,['[data-metric]','[data-metric] [role=cell]']);
    await size(360,520);
    assert.equal(await p.locator('.line.total').count(),2);
    const region=p.getByRole('region',{name:'Expense details'});
    assert(await region.evaluate(e=>e.scrollWidth>e.clientWidth && e.tabIndex===0));
    await p.focus('form.actions button');
    await tab('.table-responsive');
    assert(await region.evaluate(e=>e.matches(':focus-visible') && parseFloat(getComputedStyle(e).outlineWidth)>=3));
    await p.keyboard.press('ArrowRight');
    await p.waitForFunction(()=>document.querySelector('.table-responsive').scrollLeft>0);
    await size(1280);
    await p.waitForFunction(()=>document.querySelector('.table-responsive').tabIndex===-1);
    await go('/reports?month=2026-11-01');
    assert.match(await p.innerText('main'),/No expenses recorded for this month\./);
    assert.equal(await p.locator('table,th').count(),0);
    console.log('PASS clear filter, delete cancellation, empty reports and keyboard table scrolling');

    // Use a new account to exercise missing data and exact balance boundaries.
    await p.click('form.account button');
    await go('/register');
    const password=randomUUID(),label='W'.repeat(40),goal='M'.repeat(50),note='N'.repeat(120);
    const max='99999999.99';
    await p.fill('#name','W'.repeat(60));
    const email=randomUUID()+'@example.invalid';
    await p.fill('#email',email);
    await p.fill('#password',password);
    await p.fill('#password_confirmation',password);
    await p.click('form.stack button');
    await verifyRegistration(p,base,email);
    async function plan(opening,reserve){
      await go('/plan');
      await p.fill('#opening',opening);
      await p.fill('#reserve',reserve);
      await p.fill('#label',label);
      await p.click('#monthly-plan .primary');
      if(opening==='299.95'){
        assert.match(await p.innerText('.alert-danger'),/Total shortfall of EGP 0\.05/);
        await p.check('#shortfall');
        await p.click('#monthly-plan .primary');
      }
      await p.waitForSelector('.hero');
    }
    for(const zero of [true,false]){
      await plan(zero?'300':'299.95','300');
      assert.match(await p.innerText('.empty:has(+ a[href="/goals#create"])'),/New goal/);
      for(const path of ['/','/goals','/plan']){
        await go(path);
        const text=await p.innerText('main');
        assert.doesNotMatch(text,/shortfall of EGP 0(?!\.\d)/i);
        if(zero){
          assert.match(text,/All available money has been allocated\./);
          assert.doesNotMatch(text,/shortfall/i);
        } else if(path==='/goals'){
          assert.match(text,/shortfall of EGP 0\.05\. Additional savings are currently unavailable/);
        } else {
          assert.match(text,/You're short by EGP 0\.05/);
          assert.match(text,/-0\.05 EGP/);
        }
      }
    }
    console.log('PASS empty goals, exact zero and negative availability');

    await plan(max,max);
    await go('/goals');
    await p.fill('#create-name',goal);
    await p.fill('#create-amount',max);
    await p.click('#create button');
    await p.waitForSelector('.goalpanel');
    await go('/entry');
    await p.fill('#amount',max);
    await p.fill('#note',note);
    await p.click('#entry .primary');
    await p.check('#shortfall');
    await p.click('#entry .primary');
    await p.waitForSelector('.item');

    async function layout(path,width,dark){
      await size(width);
      await go(path);
      await theme(dark);
      if(path==='/goals') await p.click('summary');
      const faults=await p.evaluate(()=>{
        const problems=[];
        if(document.documentElement.scrollWidth>innerWidth) problems.push('page overflow');
        const all=s=>[...document.querySelectorAll(s)].filter(el=>el.getClientRects().length);
        const name=el=>el.tagName+'.'+el.className;
        for(const el of all('header,.top,nav a,.heading,h1,.panel,.hero,.big,.heroBottom,.stat,.item,.item>div,.amount,.line,.goal,.between,.check,.sub,.stack,summary,td,.inline')){
          if(el.scrollWidth>el.clientWidth+1 || el.scrollHeight>el.clientHeight+1) problems.push('clipped '+name(el));
          if(el.closest('table')) continue;
          const boxes=[...el.children].filter(c=>c.getClientRects().length).map(c=>c.getBoundingClientRect());
          for(const [i,a] of boxes.entries()){
            if(a.left<0 || a.right>innerWidth+1) problems.push('outside '+name(el));
            for(const b of boxes.slice(i+1)){
              if(Math.min(a.right,b.right)-Math.max(a.left,b.left)>1 && Math.min(a.bottom,b.bottom)-Math.max(a.top,b.top)>1)
                problems.push('overlap in '+name(el));
            }
          }
        }
        for(const el of all('.big,.heroBottom b,.stat strong,.amount,.amount b,.line b,.sub,td.text-end,.goal strong,.big bdi,.heroBottom bdi,.amount bdi,.line bdi')){
          if(!getComputedStyle(el).fontVariantNumeric.includes('tabular-nums')) problems.push('digits '+name(el));
          for(const node of el.childNodes){
            if(node.nodeType!==Node.TEXT_NODE) continue;
            for(const match of node.textContent.matchAll(/[+−-]?\d[\d,.]*/g)){
              const range=document.createRange();
              range.setStart(node,match.index);
              range.setEnd(node,match.index+match[0].length);
              if(range.getClientRects().length>1) problems.push('split '+match[0]);
            }
          }
        }
        for(const el of all('main a,main button,main input,main select,main summary')){
          const r=el.getBoundingClientRect();
          if(r.width<24 || r.height<24) problems.push('small '+name(el));
        }
        return problems;
      });
      assert.deepEqual(faults,[],path+' '+width+' dark='+dark+' '+faults.join(', '));
      if(path==='/'){
        assert.match(await p.innerText('.hero'),/-99,999,999\.99 EGP/);
        assert((await p.innerText('main')).includes(note));
        if(width===1280){
          const grid=await p.locator('.grid2').first().evaluate(el=>[el.offsetWidth,...[...el.children].map(c=>c.offsetWidth)]);
          assert.deepEqual(grid,[1120,660,440]);
        }
      }
      if(path==='/goals') assert((await p.innerText('.goal')).includes(goal));
      if(path==='/entry') assert((await p.innerText('#reserve')).includes(label));
      if(path==='/transactions') assert.match(await p.innerText('.item .amount'),/−99,999,999\.99 EGP/);
      if(path==='/reports') assert.equal(await p.innerText('tbody td.text-end'),'99,999,999.99');
    }
    for(const dark of [false,true]){
      for(const width of [360,900,1280]){
        for(const path of ['/','/transactions','/goals','/reports','/plan','/entry']) await layout(path,width,dark);
      }
    }
    for(const language of ['en','ar']){
      await p.context().addCookies([{url:base,name:'masrofy_lang',value:language}]);
      await go('/');
      assert.equal(await p.getAttribute('html','lang'),language);
      await enlargedText(320,['.heroBottom b','.daily-values b','.composition li','.stat']);
      await go('/transactions');
      for(const width of [320,1024]) await enlargedText(width,['.item .amount','.item .amount a']);
    }
    assert.deepEqual(errors,[]);
    console.log('PASS max EGP, 40/50/120 character strings, alignment and responsive layout in both themes');
  } finally {await browser.close()}
})();
