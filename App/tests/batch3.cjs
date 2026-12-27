// Pass the loopback URL of an isolated, disposable, demo-enabled instance.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {randomUUID}=require('node:crypto');
const verifyRegistration=require('./verify-registration.cjs');
const base=process.argv[2];
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));

(async()=>{
  const browser=await chromium.launch({channel:'chrome',headless:true});
  try {
    const p=await browser.newPage();
    p.setDefaultTimeout(6000);
    const errors=[];
    p.on('pageerror',err=>errors.push(err.message));
    await p.addInitScript(()=>{window.print=()=>window.printRequested=true});
    const go=async path=>{
      assert.equal((await p.goto(base+path)).status(),200,path);
      await p.evaluate(()=>document.fonts.ready);
    };
    const theme=async dark=>{
      if(await p.getAttribute('.theme-toggle','aria-pressed')!==String(dark)) await p.click('.theme-toggle');
      await p.evaluate(()=>Promise.all(document.getAnimations().map(a=>a.finished)));
      assert.equal(await p.getAttribute('html','data-bs-theme'),dark?'dark':'light');
    };
    const search=p.getByRole('searchbox',{name:'Search notes'});
    const clear=p.getByRole('button',{name:'Clear search'});
    const rows=p.locator('.item:visible');
    const active=s=>p.evaluate(selector=>document.activeElement.matches(selector),s);
    async function matches(query,count,total=6){
      await search.fill(query);
      assert.equal(await rows.count(),count,query);
      const filtered=query.trim() || await p.inputValue('#filter');
      const status=await p.innerText('#match-count[aria-live=polite]');
      assert.equal(status,total && filtered?'Showing '+count+' of '+total+' entries':'');
      assert.equal(await p.isVisible('#none'),count===0 && total>0);
    }
    async function searchLayout(){
      await search.fill('campus');
      const ratios=await p.evaluate(()=>{
        const lum=c=>c.match(/\d+/g).slice(0,3).map(x=>x/255)
          .map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4)
          .reduce((sum,x,i)=>sum+x*[.2126,.7152,.0722][i],0);
        const panel=lum(getComputedStyle(document.querySelector('#transactions')).backgroundColor);
        const contrast=c=>(Math.max(lum(c),panel)+.05)/(Math.min(lum(c),panel)+.05);
        return ['#note-search','#filter'].map(s=>{
          const el=document.querySelector(s);
          el.focus();
          const css=getComputedStyle(el);
          return [contrast(css.borderColor),contrast(css.outlineColor),parseFloat(css.outlineWidth)];
        });
      });
      for(const [border,focus,width] of ratios) assert(border>=3 && focus>=3 && width>=3,JSON.stringify(ratios));
      assert(await p.evaluate(()=>{
        const rect=s=>document.querySelector(s).getBoundingClientRect();
        const a=rect('#note-search'),b=rect('#filter'),c=rect('#clear-search');
        return document.documentElement.scrollWidth<=innerWidth &&
          [a,b,c].every(r=>r.height>=44 && r.left>=0 && r.right<=innerWidth) &&
          c.width>=44 && c.right<=a.right && c.left>a.left+100 &&
          (a.bottom<b.top || a.right<b.left) &&
          [...document.querySelectorAll('.transaction-tools,.transaction-tools label,#filter')]
            .every(el=>el.scrollWidth<=el.clientWidth+1);
      }),'Search control size or overlap at '+p.viewportSize().width);
    }

    await go('/login');
    await p.click('[action="/demo"] button');
    const overview=async()=>p.locator('.hero,.stats,.rows').allInnerTexts();
    await p.waitForSelector('.hero');
    const before=await overview();
    await go('/transactions');
    await matches('  CaMpUs  ',1);
    assert.equal(await rows.first().getAttribute('data-note'),'Campus lunch');
    // Include actual rendered date, amount and category text as well as absent strings.
    for(const query of ['2026','100','21 Dec','85','Food','a(b)[c]','.','(','[','&','"']) await matches(query,0);
    await matches('CAMPUS',1);
    await p.selectOption('#filter',{label:'Books'});
    assert.equal(await rows.count(),0);
    assert.match(await p.innerText('#none'),/No entries match/);
    await search.focus();
    await p.keyboard.press('Tab');
    assert(await active('#clear-search'));
    await p.keyboard.press('Enter');
    assert(await active('#note-search'));
    assert.equal(await search.inputValue(),'');
    assert.equal(await p.innerText('#filter option:checked'),'Books');
    await matches('   ',1);
    assert.equal(await rows.first().getAttribute('data-note'),'Course books');
    await matches('campus',0);
    await p.getByRole('button',{name:'Clear filter'}).click();
    assert(await active('#filter'));
    assert.equal(await search.inputValue(),'');
    assert.equal(await p.inputValue('#filter'),'');
    await matches('   ',6);
    for(const dark of [false,true]){
      await theme(dark);
      for(const width of [360,900,950,1280]){
        await p.setViewportSize({width,height:820});
        await searchLayout();
      }
    }
    await go('/');
    assert.deepEqual(await overview(),before);
    assert.equal(await p.locator('#transactions,#note-search,.item[data-note]').count(),0);
    assert.equal(await rows.count(),4);
    console.log('PASS combined note/category matching, clear actions, live status, layout and unchanged Overview');

    async function printCheck(month,empty=false){
      const heading=p.locator('main h1');
      await p.waitForLoadState('load');
      await p.evaluate(()=>document.fonts.ready);
      assert((await heading.innerText()).includes(month));
      assert.match(await heading.innerText(),/Monthly report \(EGP\)/);
      let lightHeader;
      for(const dark of [false,true]){
        await theme(dark);
        await p.emulateMedia({media:'print'});
        const header=await p.locator('.comparison-head').evaluateAll(els=>els.map(el=>getComputedStyle(el).backgroundColor));
        if(dark) assert.deepEqual(header,lightHeader,'Printed comparison headers must stay light');
        else lightHeader=header;
        const issues=await p.evaluate(empty=>{
          const issues=[];
          const css=s=>getComputedStyle(document.querySelector(s));
          for(const s of ['nav','.skip','.account','.theme-toggle','form.actions','[name=month]','#print-report','.eyebrow']){
            if(css(s).display!=='none') issues.push('visible '+s);
          }
          for(const el of document.querySelectorAll('html,body,header,.panel,th,td')){
            const style=getComputedStyle(el);
            if(style.backgroundColor!=='rgb(255, 255, 255)' || style.color!=='rgb(19, 42, 57)') issues.push('palette '+el.tagName);
          }
          for(const s of ['.brand','main h1','.grid2 .panel:first-child h2','.grid2 .panel:last-child h2','.line.total']){
            if(!document.querySelector(s).getClientRects().length) issues.push('hidden '+s);
          }
          if(!empty){
            if(css('.table-responsive').overflow!=='visible' || css('thead').display!=='table-header-group') issues.push('table');
            if(css('tr').breakInside!=='avoid') issues.push('splitting rows');
            for(const el of document.querySelectorAll('.track,.track>div')){
              if(parseFloat(getComputedStyle(el).borderTopWidth)<1) issues.push('missing progress border');
            }
            if(!document.querySelector('.goal .between').innerText.includes('%')) issues.push('missing percentage');
          }
          for(const el of document.querySelectorAll('body,.panel,.line,td,.table-responsive,.reserve-name')){
            if(el.scrollWidth>el.clientWidth+1) issues.push('overflow '+el.tagName);
          }
          return issues;
        },empty);
        assert.deepEqual(issues,[],month+' dark='+dark+' '+issues.join(', '));
        assert.match(await p.innerText('.brand'),/Masrofy/);
        const content=await p.innerText('main');
        for(const text of [month,'EGP','Expenses by category','Budget breakdown','Monthly balance','Available to spend']) assert(content.includes(text),text);
        if(empty){
          assert.match(content,/No expenses recorded for this month\./);
          assert.equal(await p.locator('table,th').count(),0);
        } else assert(await p.isVisible('.table-responsive tbody tr'));
        await p.emulateMedia({media:'screen'});
        assert.equal(await p.getAttribute('html','data-bs-theme'),dark?'dark':'light');
        assert(await p.isVisible('nav'));
      }
    }
    await go('/reports');
    const print=p.getByRole('button',{name:'Print report'});
    assert.equal(await print.getAttribute('type'),'button');
    assert((await print.boundingBox()).height>=44);
    await p.focus('#main');
    await p.keyboard.press('Tab');
    assert(await active('#print-report'));
    await p.keyboard.press('Enter');
    assert(await p.evaluate(()=>window.printRequested));
    assert.equal(await p.locator('select option').count(),2);
    await p.setViewportSize({width:794,height:1123});
    await printCheck('December 2026');
    await p.selectOption('[name=month]','2026-11-01');
    await p.click('form.actions button');
    await printCheck('November 2026',true);
    assert.match(await p.innerText('.grid2'),/3,400 EGP/);
    await p.selectOption('[name=month]','2026-12-01');
    await p.click('form.actions button');
    await p.waitForSelector('tbody');
    assert.match(await p.innerText('main h1'),/December 2026/);
    console.log('PASS print shortcut, historical month selection and light print rendering in both themes');

    await p.click('form.account button');
    await go('/register');
    const password=randomUUID();
    await p.fill('#name','Print test');
    const email=randomUUID()+'@example.invalid';
    await p.fill('#email',email);
    await p.fill('#password',password);
    await p.fill('#password_confirmation',password);
    await p.click('form.stack button');
    await verifyRegistration(p,base,email);
    const label='W'.repeat(40),max='99999999.99';
    await p.fill('#opening',max);
    await p.fill('#reserve',max);
    await p.fill('#label',label);
    await p.click('#monthly-plan .primary');
    await p.waitForSelector('.hero');
    await go('/transactions');
    await matches('nothing',0,0);
    assert.match(await p.innerText('.rows'),/Nothing recorded this month/);
    await clear.click();
    await go('/reports');
    const month=await p.innerText('option:checked');
    await printCheck(month,true);

    const category='M'.repeat(40);
    await go('/categories');
    await p.fill('#name',category);
    await p.click('form[action="/tools/create-category"] button');
    await p.waitForSelector('.alert-success');
    await go('/entry');
    await p.selectOption('#kind',{label:'Income · Gift'});
    await p.fill('#amount','100');
    await p.click('#entry .primary');
    await p.waitForSelector('.item');
    await go('/entry');
    const note='a(b)[c]. & "quoted" <tag>'.padEnd(120,'N');
    await p.fill('#amount',max);
    await p.selectOption('#kind',{label:'Expense · '+category});
    await p.fill('#note',note);
    await p.check('#use-reserve');
    await p.click('#entry .primary');
    await p.waitForSelector('.item');
    assert.equal(await p.locator('.item[data-note=""]').count(),1);
    await matches('Gift',0,2);
    for(const part of ['a(b)[c]','.','&','"quoted"','<tag>']){
      await matches(part,1,2);
      assert.equal(await rows.first().getAttribute('data-note'),note);
    }
    await matches('  ',2,2);
    await clear.click();
    assert.equal(await rows.count(),2);
    await go('/reports');
    // An A4 sheet with 14 mm margins leaves about 688 CSS pixels for the content.
    await p.setViewportSize({width:688,height:1123});
    await printCheck(month);
    await p.emulateMedia({media:'print'});
    const report=await p.innerText('main');
    for(const text of [label,category,note,'99,999,999.99']) assert(report.includes(text),text);
    assert.match(await p.innerText('tbody'),/Reserve/);
    const pdf=await p.pdf({format:'A4',printBackground:false});
    assert.equal(pdf.subarray(0,5).toString(),'%PDF-');
    assert(pdf.length>1000);
    await p.emulateMedia({media:'screen'});
    await go('/entry');
    await p.selectOption('#kind',{label:'Expense · Books'});
    await p.fill('#amount','0.01');
    await p.click('#entry .primary');
    await p.waitForSelector('.item');
    await go('/reports');
    assert.match(await p.innerText('.grid2'),/Books <0\.1%/);
    assert.match(await p.innerText('.grid2'),/>99\.9%/);
    console.log('PASS empty month, blank and escaped notes, max amount, reserve and A4 PDF buffer ('+pdf.length+' bytes)');
    assert.deepEqual(errors,[]);
  } finally {await browser.close()}
})();
