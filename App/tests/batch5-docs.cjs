// Serve docs/ over loopback, then run node tests/batch5-docs.cjs http://127.0.0.1:PORT
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const base=(process.argv[2] || '').replace(/\/$/,'');
assert(/^http:\/\/(?:127\.0\.0\.1|localhost):\d+$/.test(base),'Expected a local static server URL');
const pages=['index.html','transactions.html','plan.html','goals.html','reports.html'];
const notes=['Campus lunch','Movie night','Study supplies','Groceries','Course books','Monthly allowance'];
const themeButton='.theme-toggle';
const widths=[360,900,950,1280];

async function visit(p,file){
  const response=await p.goto(base+'/'+file);
  assert.equal(response.status(),200,file);
  assert.equal(p.url(),base+'/'+file);
  await p.evaluate(()=>document.fonts.ready);
}

async function checkTheme(p,dark){
  await p.waitForFunction(value=>document.documentElement.dataset.bsTheme===value,dark?'dark':'light');
  assert.equal(await p.getAttribute(themeButton,'aria-pressed'),String(dark));
  assert.equal(await p.evaluate(()=>localStorage.getItem('masrofy.theme')),dark?'dark':'light');
}

async function themes(p){
  await visit(p,pages[0]);
  await p.getByRole('button',{name:'Dark mode'}).click();
  await checkTheme(p,true);
  await p.click('nav a[href="plan.html"]');
  await checkTheme(p,true);
  const second=await p.context().newPage();
  await visit(second,'goals.html');
  await checkTheme(second,true);
  await second.click(themeButton);
  await checkTheme(p,false);
  await second.close();
  await p.bringToFront();
  console.log('Theme persistence, navigation and cross-tab sync passed');
}

// Browser-side checks use rendered colors and geometry, including the short dialog.
function inspectLayout(){
  const modal=document.querySelector('dialog[open]');
  const scope=modal || document;
  const check=(ok,message)=>{if(!ok) throw Error(location.pathname+' '+innerWidth+'px '+message)};
  const lum=color=>color.match(/\d+/g).slice(0,3).map(n=>n/255)
    .map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4)
    .reduce((sum,x,i)=>sum+x*[.2126,.7152,.0722][i],0);
  function contrast(a,b,what){
    const x=lum(a),y=lum(b);
    const ratio=(Math.max(x,y)+.05)/(Math.min(x,y)+.05);
    check(ratio>=3,what+' contrast '+ratio);
  }
  check(document.documentElement.scrollWidth<=innerWidth,'horizontal overflow');
  if(modal) check(modal.scrollWidth<=modal.clientWidth && modal.offsetHeight<=innerHeight,'dialog overflow');
  check(getComputedStyle(document.body).fontVariantNumeric.includes('tabular-nums'),'numerals');
  const controls=[...scope.querySelectorAll('a:not(.skip),button,input,select,summary')]
    .filter(el=>el.getClientRects().length);
  for(const [i,el] of controls.entries()){
    const r=el.getBoundingClientRect(),name=el.outerHTML.slice(0,70);
    check(r.height>=44 && r.width>=44,'small target '+name);
    // Dates extend inside a horizontally scrollable plot. Check its viewport and the full hit area.
    const viewport=el.closest('.plot-wrap');
    if(viewport){
      const box=viewport.getBoundingClientRect();
      const x=r.left-box.left+viewport.scrollLeft;
      check(box.left>=0 && box.right<=innerWidth && getComputedStyle(viewport).overflowX==='auto' &&
        x>=0 && x+r.width<=viewport.scrollWidth+1,'unreachable date '+name);
      const label=el.querySelector('small').getBoundingClientRect();
      check(label.width<=r.width && label.bottom<=box.bottom,'clipped date '+name);
    } else check(r.left>=0 && r.right<=innerWidth && el.scrollWidth<=el.clientWidth+1 &&
      el.scrollHeight<=el.clientHeight+1,'clipped '+name);
    for(const other of controls.slice(0,i)){
      const b=other.getBoundingClientRect();
      // The clear button occupies dedicated padding inside the search input.
      if(el.id==='clear-search' && other.id==='note-search'){
        check(r.left>=b.right-parseFloat(getComputedStyle(other).paddingRight),'search text obscured');
      } else {
        // Only the visible portions of two different scroll containers can overlap.
        const bounds=e=>e.closest('.plot-wrap')?.getBoundingClientRect()||{left:0,right:innerWidth};
        const aClip=bounds(el),bClip=bounds(other);
        check(Math.max(r.left,b.left,aClip.left,bClip.left)>=Math.min(r.right,b.right,aClip.right,bClip.right)
          || r.top>=b.bottom || b.top>=r.bottom,'overlap '+name);
      }
    }
    if(el.matches('input,select')){
      const style=getComputedStyle(el);
      const bg=getComputedStyle(el.closest('.panel,dialog')).backgroundColor;
      contrast(style.borderTopColor,bg,'outer border');
      contrast(style.borderTopColor,style.backgroundColor,'inner border');
    }
  }
  for(const bar of scope.querySelectorAll('.track')){
    contrast(getComputedStyle(bar).backgroundColor,getComputedStyle(bar.firstElementChild).backgroundColor,'progress');
  }
  const focus=document.activeElement;
  check(focus.matches(':focus-visible'),'keyboard focus');
  const ring=getComputedStyle(focus);
  check(ring.outlineStyle!=='none' && parseFloat(ring.outlineWidth)>=2,'focus ring');
  contrast(ring.outlineColor,getComputedStyle(focus.closest('header,.panel,dialog,body')).backgroundColor,'focus');
}

async function tabTo(p,selector,key='Tab'){
  await p.keyboard.press(key);
  assert(await p.locator(selector).evaluate(el=>el===document.activeElement),key+' to '+selector);
}

async function shell(p,file,width,dark){
  await p.setViewportSize({width,height:820});
  await visit(p,file);
  await checkTheme(p,dark);
  assert.equal(await p.getAttribute('nav [aria-current=page]','href'),file);
  assert.deepEqual(await p.locator('nav a').evaluateAll(links=>links.map(a=>a.getAttribute('href'))),pages);
  const links=await p.locator('a').evaluateAll(links=>links.map(a=>a.getAttribute('href')));
  assert(links.every(href=>pages.includes(href) || href==='#main'));
  assert.equal(await p.innerText('.demo'),'Preview');
  assert.match(await p.innerText('footer'),/Read-only preview.*Laravel app/s);
  assert.equal(await p.locator('form:not([method=dialog]),form[action],a[download],.avatar').count(),0);
  assert.equal(await p.locator('link[href="assets/site.css?v=9"],script[src="assets/site.js?v=9"],script[src="assets/language.js?v=9"]').count(),3);
  assert(await p.evaluate(()=>[...document.images].every(img=>img.complete && img.naturalWidth>0)));
  await tabTo(p,'.skip');
  await p.keyboard.press('Enter');
  assert(await p.locator('main#main[tabindex="-1"]').evaluate(el=>document.activeElement===el));
  const nav=pages.map(file=>'nav a[href="'+file+'"]');
  const order=width<=950?[themeButton,'.language',...nav]:[...nav,themeButton,'.language'];
  await p.focus('.brand');
  // Tab may scroll the page after following the skip link. Compare document coordinates.
  const position=selector=>p.locator(selector).evaluate(el=>{
    const r=el.getBoundingClientRect();
    return {x:r.x,y:r.y+scrollY,width:r.width,height:r.height};
  });
  let last=await position('.brand');
  for(const selector of order){
    await tabTo(p,selector);
    const r=await position(selector);
    assert(r.y>=last.y+last.height || (r.x>=last.x+last.width && r.y+r.height>last.y),file+' '+width+' visual order '+selector);
    last=r;
  }
  if(file==='transactions.html') await tabTo(p,'#note-search');
  if(file==='plan.html') await tabTo(p,'[name=opening]');
  if(file==='goals.html') await tabTo(p,'.goalpanel:first-child summary');
  if(file==='reports.html') await tabTo(p,'#print-report');
  await p.evaluate(inspectLayout);
  if(file==='reports.html'){
    const table=p.getByRole('region',{name:'Expense details'});
    assert.equal(await table.evaluate(el=>el.tabIndex),width===360?0:-1);
    if(width===360){
      await tabTo(p,'.table-responsive');
      await p.keyboard.press('ArrowRight');
      await p.waitForFunction(()=>document.querySelector('.table-responsive').scrollLeft>0);
    }
  }
}

async function calculator(p){
  await p.setViewportSize({width:360,height:520});
  await visit(p,'index.html');
  assert.deepEqual(await p.locator('.hero .big,.heroBottom b,.guide .big,.stat strong').allInnerTexts(),
    ['1,200 EGP','1,500 EGP','300 EGP','120 EGP / day','500 EGP','1,000 EGP','0 EGP']);
  assert.equal(await p.innerText('.days'),'10 days left');
  const opener='[data-open=preview]',amount='#calculator [name=amount]';
  const result=p.getByRole('group',{name:'Purchase estimate'});
  const close='[data-close]',done='#calculator .primary';
  await p.evaluate(()=>document.addEventListener('invalid',()=>window.invalidField=true,true));
  for(const exit of ['Escape',close,done]){
    await p.click(opener);
    assert.equal(await p.inputValue(amount),'');
    for(const [value,left] of [['874.50','325.50'],['874.95','325.05'],['1200','0'],['1100','100']]){
      await p.fill(amount,value);
      assert.equal(await result.locator('.line b').first().innerText(),left+' EGP');
      assert.doesNotMatch(await result.innerText(),/shortfall/i);
    }
    // With 1,200 free, 1,100 leaves 100. At 1,300 only the reserve is short.
    await p.fill(amount,'1300');
    assert.equal(await result.locator('.line',{hasText:'Reserve shortfall'}).locator('b').innerText(),'100 EGP');
    assert.doesNotMatch(await result.innerText(),/Cash shortfall/);
    await p.fill(amount,'1550');
    assert.equal(await result.locator('.line',{hasText:'Cash shortfall'}).locator('b').innerText(),'50 EGP');
    assert.equal(await p.locator('#calculator :is([name=ack],[type=checkbox])').count(),0);
    await tabTo(p,close,'Shift+Tab');
    await tabTo(p,done,'Shift+Tab');
    await tabTo(p,close);
    await tabTo(p,amount);
    await p.evaluate(inspectLayout);
    for(const s of ['[name=category]','[name=note]','.result',done]){
      await tabTo(p,s);
      assert(await p.locator(s).evaluate(el=>{
        const r=el.getBoundingClientRect(),d=el.closest('dialog').getBoundingClientRect();
        return r.top>=d.top && r.bottom<=d.bottom;
      }),'dialog reachability '+s);
    }
    if(exit==='Escape') await p.keyboard.press('Escape');
    else await p.click(exit);
    await p.waitForFunction(()=>!document.querySelector('dialog').open &&
      document.activeElement.matches('[data-open]') && !document.querySelector('[name=amount]').value);
    assert(!await p.evaluate(()=>!!window.invalidField));
    assert.equal(p.url(),base+'/index.html');
  }
}

async function transactions(p){
  await visit(p,'transactions.html');
  const search=p.getByRole('searchbox',{name:'Search notes'});
  const rows=p.locator('.rows .item:visible');
  const count=p.locator('#match-count[role=status][aria-live=polite]');
  assert.deepEqual(await rows.evaluateAll(els=>els.map(el=>el.dataset.note)),notes);
  assert.deepEqual(await rows.locator('.flex-grow-1 b').allTextContents(),notes);
  assert.deepEqual(await rows.locator('.amount').allInnerTexts(),
    ['−85 EGP','−160 EGP','−185 EGP','−260 EGP','−310 EGP','+500 EGP']);
  await search.fill(' CAMPUS ');
  assert.equal(await count.innerText(),'Showing 1 of 6 entries');
  assert.equal(await rows.locator('b').first().innerText(),'Campus lunch');
  await p.evaluate(inspectLayout);
  for(const query of ['2026','100','[.*+?','<&"','Food']){
    await search.fill(query);
    assert.equal(await rows.count(),0);
    assert.equal(await count.innerText(),'Showing 0 of 6 entries');
  }
  await search.fill('campus');
  await p.selectOption('#filter',{label:'Books'});
  assert.equal(await rows.count(),0);
  assert(await p.getByText('No entries match your filters.').isVisible());
  await p.getByRole('button',{name:'Clear search'}).click();
  assert.equal(await p.innerText('#filter option:checked'),'Books');
  assert.equal(await rows.locator('.flex-grow-1 b').innerText(),'Course books');
  await search.fill('campus');
  await p.getByRole('button',{name:'Clear filter'}).click();
  assert.equal(await search.inputValue(),'');
  assert.equal(await p.inputValue('#filter'),'');
  assert.equal(await rows.count(),6);
  assert.equal(await count.innerText(),'');
  assert(await p.isHidden('#none'));

  await p.selectOption('#filter','1');
  const visibleCategories=()=>rows.evaluateAll(els=>els.map(el=>el.dataset.category));
  assert.deepEqual(await visibleCategories(),['1','1']);
  await p.click('nav a[href="reports.html"]');
  await p.waitForURL(base+'/reports.html');
  await p.evaluate(()=>document.fonts.ready);
  await p.goBack();
  assert.equal(await p.inputValue('#filter'),'1');
  assert.deepEqual(await visibleCategories(),['1','1'],'Restored category must match the visible entries');
}

async function compactLayouts(p){
  await visit(p,'transactions.html');
  for(const dir of ['ltr','rtl']){
    if(dir==='rtl'){
      await p.click('.language');
      await p.waitForSelector('html[dir=rtl]');
      await p.evaluate(()=>document.fonts.ready);
    }
    for(const width of [320,768]){
      await p.setViewportSize({width,height:820});
      const links=await p.locator('nav a').evaluateAll(els=>els.map(el=>el.offsetTop));
      assert.equal(new Set(links).size,1,dir+' navigation row at '+width);
      assert(await p.locator('.transaction-tools h2').evaluate(el=>
        el.scrollWidth<=el.clientWidth+1 && el.offsetHeight<parseFloat(getComputedStyle(el).lineHeight)*1.5
      ),dir+' month heading at '+width);
      assert(await p.locator('.amount b').evaluateAll(els=>els.length===6 && els.every(el=>{
        const number=el.querySelector('bdi');
        if(!number || !/^[−+]/.test(number.textContent))return false;
        const part=document.createRange();
        function left(i){
          part.setStart(number.firstChild,i);
          part.setEnd(number.firstChild,i+1);
          return part.getBoundingClientRect().left;
        }
        return left(0)<left(1);
      })),dir+' leading signs at '+width);
    }
    await p.setViewportSize({width:951,height:820});
    await p.addStyleTag({content:'html {font-size:200%}'});
    assert(await p.locator('.transaction-tools h2').evaluate(el=>
      el.clientWidth>0 && el.scrollWidth<=el.clientWidth+1 && document.documentElement.scrollWidth<=innerWidth
    ),dir+' enlarged month heading');
    await p.setViewportSize({width:320,height:820});
    await visit(p,'index.html');
    await p.addStyleTag({content:'html {font-size:200%}'});
    for(const selector of ['.stat','.stat>div','.stat strong','.item small']){
      assert(await p.locator(selector).evaluateAll(els=>els.length>0 &&
        els.every(el=>el.scrollWidth<=el.clientWidth+1)),dir+' enlarged '+selector);
    }
    await visit(p,'transactions.html');
  }
  await p.setViewportSize({width:320,height:568});
  await visit(p,'reports.html');
  assert(await p.locator('.table-responsive').evaluate(el=>{
    const region=el.getBoundingClientRect();
    return [0,-el.scrollWidth].every(x=>{
      el.scrollLeft=x;
      const cell=el.querySelector('td.text-end').getBoundingClientRect();
      return cell.left>=region.left-1 && cell.right<=region.right+1;
    });
  }),'Arabic report amounts stay in view while scrolling');
  console.log('Compact tour navigation, month, signed rows and pinned report amounts passed');
}

async function planAndGoals(p){
  await visit(p,'plan.html');
  assert.equal(await p.inputValue('[aria-describedby=opening-hint][readonly]'),'2000.00');
  assert(await p.isVisible('#opening-hint'));
  assert.equal(await p.inputValue('[name=reserve][readonly]'),'300.00');
  assert.equal(await p.inputValue('[name=label][readonly]'),'Campus transport');
  assert.match(await p.innerText('main'),/Choosing Transport alone does not spend the reserve/);
  await visit(p,'goals.html');
  assert.deepEqual(await p.locator('.goal-title strong').allTextContents(),['20%','60%']);
  for(const summary of await p.locator('summary').all()) await summary.click();
  assert.deepEqual(await p.locator('details .line:visible span').allInnerTexts(),['28 Nov 2026','28 Nov 2026']);
  assert.deepEqual(await p.locator('details .line:visible b').allInnerTexts(),['1,000 EGP','2,400 EGP']);
  assert.match(await p.innerText('main'),/3,400 EGP in November and 0 EGP in December.*Archive goal.*read-only.*Restore goal/s);
}

async function reports(p){
  await p.setViewportSize({width:1280,height:820});
  await visit(p,'reports.html');
  await checkTheme(p,true);
  assert.equal(await p.innerText('h1'),'December 2026 — Monthly report (EGP)');
  assert.equal(await p.innerText('#comparison-period'),'December 2026 (Month to date) vs. November 2026');
  assert.deepEqual(await p.locator('.line.total b').allInnerTexts(),['1,500 EGP','1,200 EGP']);
  assert.deepEqual(await p.locator('tbody td:nth-child(3)').allInnerTexts(),notes.slice(0,5));
  assert.equal(await p.locator('#export-csv,select,[href*="format=csv"]').count(),0);
  const actual=await p.locator('[data-metric]').evaluateAll(rows=>rows.map(row=>[
    row.querySelector('b').innerText,
    ...[...row.querySelectorAll('[role=cell]')].map(el=>el.querySelector('span:nth-child(2)').innerText.replace(/\s+/g,' ')),
    row.querySelector('.trend').classList.contains('favorable')
  ]));
  assert.deepEqual(actual,[
    ['Income','500 EGP','0 EGP','+500 EGP Up','—',true],
    ['Expenses','1,000 EGP','0 EGP','+1,000 EGP Up','—',false],
    ['Savings','0 EGP','3,400 EGP','-3,400 EGP Down','-100%',false],
    ['Available to spend','1,200 EGP','100 EGP','+1,100 EGP Up','+1100%',true]
  ]);
  const color=key=>p.locator('[data-metric='+key+'] .trend').evaluate(el=>getComputedStyle(el).color);
  assert.notEqual(await color('expenses'),await color('income'));
  await p.evaluate(()=>{window.print=()=>window.printed=true});
  await p.getByRole('button',{name:'Print report'}).click();
  assert(await p.evaluate(()=>window.printed));
  await p.emulateMedia({media:'print'});
  for(const selector of ['nav','.account','.actions','.skip','.demo','footer']) assert(await p.isHidden(selector),selector);
  assert(await p.isVisible('.comparison-head'));
  const printHeader=()=>p.locator('.comparison-head').evaluate(el=>getComputedStyle(el).backgroundColor);
  const darkPrintHeader=await printHeader();
  await p.locator('.theme-toggle').evaluate(button=>button.click());
  assert.equal(await printHeader(),darkPrintHeader,'Printed comparison headers must stay light');
  await p.locator('.theme-toggle').evaluate(button=>button.click());
  assert.equal(await p.locator('.table-responsive').evaluate(el=>getComputedStyle(el).overflow),'visible');
  assert(await p.isHidden('#insights'));
  assert(await p.evaluate(()=>[...document.querySelectorAll('body,section.panel:not(.graph),th,td,.trend,.trend small')].every(el=>{
    const s=getComputedStyle(el);
    return (el.matches('.trend,.trend small') || s.backgroundColor==='rgb(255, 255, 255)') &&
      s.color==='rgb(19, 42, 57)' && el.getBoundingClientRect().height>0;
  })));
  const pdf=await p.pdf({format:'A4',printBackground:false});
  assert.equal(pdf.subarray(0,5).toString(),'%PDF-');
  assert(pdf.length>10000 && pdf.subarray(-64).includes('%%EOF'));
  await p.emulateMedia({media:'screen'});
  console.log('Report comparison, print styles and in-memory A4 PDF passed');
}

(async()=>{
  const browser=await chromium.launch({channel:'chrome',headless:true});
  try {
    const context=await browser.newContext();
    context.setDefaultTimeout(6000);
    const errors=[],assets=new Set();
    context.on('page',page=>{
      page.on('pageerror',err=>errors.push(err.message));
      page.on('console',msg=>{if(msg.type()==='error') errors.push(msg.text())});
    });
    context.on('requestfailed',req=>errors.push(req.url()+' '+req.failure().errorText));
    context.on('response',res=>{
      if(res.status()>=400) errors.push(res.status()+' '+res.url());
      if(res.ok()) assets.add(new URL(res.url()).pathname);
    });
    await context.route('**/*',route=>{
      const req=route.request();
      if(req.method()==='GET' && req.url().startsWith(base+'/')) return route.continue();
      errors.push('Unexpected request '+req.url());
      return route.abort();
    });
    const p=await context.newPage();
    await themes(p);
    await planAndGoals(p);
    for(const dark of [false,true]){
      if(dark) await p.click(themeButton);
      for(const width of widths){
        for(const file of pages) await shell(p,file,width,dark);
      }
      await calculator(p);
      await transactions(p);
      console.log(dark?'Dark':'Light','passed all pages at',widths,'plus calculator and filters');
    }
    await reports(p);
    await compactLayouts(p);
    for(const file of ['bootstrap.min.css','icons.css','site.css','site.js','jakarta.woff2','icons.woff2','mark.svg','note.svg']){
      assert(assets.has('/assets/'+file),'missing '+file);
    }
    assert.deepEqual(errors,[]);
    console.log('Static tour passed with no network, console or page errors');
  } finally {
    await browser.close();
  }
})().catch(err=>{console.error(err);process.exitCode=1});
