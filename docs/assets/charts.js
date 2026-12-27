// All amounts supplied to the report are integer piastres.
(()=>{
  const root=document.getElementById('insights');
  if(!root) return;
  const {history,labels,daily,bars,current}=JSON.parse(document.getElementById('report-data').textContent);
  const ar=document.documentElement.lang==='ar';
  const tr=(en,eg)=>ar?eg:en;
  const whole=new Intl.NumberFormat('en-US',{maximumFractionDigits:0});
  const fraction=new Intl.NumberFormat('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  const amount=v=>(v%100 ? fraction : whole).format(v/100);
  const fmt=v=>v==null?'—':amount(v)+tr(' EGP',' جنيه');
  const locale=tr('en-GB','ar-EG-u-nu-latn');
  const monthName=new Intl.DateTimeFormat(locale,{month:'short'});
  const fullDay=new Intl.DateTimeFormat(locale,{day:'numeric',month:'short',year:'numeric'});
  const income='var(--income)', expenseColor='var(--c3)', savings='var(--c2)';
  function node(parent,tag,cls='',text=''){
    const n=document.createElement(tag);
    n.className=cls;
    n.textContent=text;
    parent.append(n);
    return n;
  }
  function button(parent,text,fn){
    const n=node(parent,'button','secondary',text);
    n.type='button';
    n.onclick=fn;
    return n;
  }
  function table(parent,titles,rows){
    const d=node(parent,'details','figures');
    node(d,'summary','',tr('View figures','شوف الأرقام'));
    const wrap=node(d,'div','figure-scroll');
    columns.observe(wrap);
    const grid=node(wrap,'div','figure-grid');
    grid.setAttribute('role','table');
    grid.setAttribute('aria-label',parent.closest('.graph').querySelector('h3').textContent);
    [titles,...rows].forEach((row,i)=>{
      const line=node(grid,'div','figure-line');
      line.setAttribute('role','row');
      row.forEach(val=>node(line,'span','',val).setAttribute('role',i?'cell':'columnheader'));
    });
  }
  function card(title,wide=false){
    const parent=node(graphs,'section','panel graph'+(wide?' span-wide':''));
    node(parent,'h3','',title);
    return parent;
  }
  const timeline=Object.entries(history);
  const monthKey=timeline.at(-1)[0];
  const selected=history[monthKey];
  const groups=Object.entries(selected[3]).sort((a,b)=>b[1]-a[1]);
  const expense=tr('Expenses','المصاريف');
  const names=id=>labels[id][1]?labels[id][0]:(window.masrofyText?.(labels[id][0])??labels[id][0]);
  const noData=tr('No plan','مفيش خطة');
  const opts=node(root,'div','between flex-wrap');
  node(opts,'h2','',tr('Spending insights','تحليل مصاريفك'));
  const ranges=node(opts,'div','actions');
  ranges.setAttribute('role','group');
  ranges.setAttribute('aria-label',tr('Trend and comparison period','فترة المقارنة وتغيّر المصاريف'));
  let period=6,category='';
  for(const n of [3,6,12]){
    const btn=button(ranges,n+tr(' months',' شهور'),()=>{if(n!==period) setPeriod(n)});
    btn.dataset.period=n;
  }
  const insight=node(root,'p','result mt-3');
  const graphs=node(root,'div','graph-grid mt-3');
  insight.setAttribute('role','status');
  // Keep the newest date at the end of a whole number of visible date columns.
  // A resize must not move a user's keyboard focus off-screen.
  const columns=new ResizeObserver(entries=>{
    const rem=parseFloat(getComputedStyle(document.documentElement).fontSize);
    for(const {target,contentRect} of entries) {
      if(!contentRect.width) continue;
      if(target.classList.contains('figure-scroll')){
        target.tabIndex=target.scrollWidth>target.clientWidth ? 0 : -1;
        continue;
      }
      const grid=target.firstElementChild;
      const count=grid.querySelectorAll('.plot-point').length;
      const step=Math.max(44,rem*(grid.closest('.daily-graph') ? 2.75 : 4));
      const page=Math.max(1,Math.floor(contentRect.width/step));
      grid.style.width=page<count ? (Math.max(step,contentRect.width/page)*count)+'px' : '100%';
      target.closest('.plot-data').querySelector('.scroll-hint').hidden=page>=count;
      if(target.contains(document.activeElement)) {
        document.activeElement.scrollIntoView({inline:'nearest',block:'nearest'});
      } else target.scrollLeft=target.scrollWidth;
    }
  });

  function distribution(){
    const total=selected[1];
    const main=card(tr('Where money went','فلوسك راحت فين؟'));
    if(!groups.length){
      node(main,'p','muted',tr('No expenses this month.','مفيش مصاريف الشهر ده.'));
      return;
    }
    const ring=node(main,'div','ring');
    if (amount(total).length>8) ring.classList.add('long-total');
    const center=node(ring,'b','',fmt(total));
    const stops=[];
    const palette=['var(--c3)','var(--c1)','var(--income)','var(--c2)'];
    let edge=0;
    for(const [i,[id,value]] of groups.entries()){
      const percent=100*value/total;
      // Round the piastre ratio to tenths before formatting, matching PHP at ties.
      let share=(Math.round(1000*value/total)/10).toFixed(1)+'%';
      if(percent<.1) share='<0.1%';
      else if(percent>99.9 && value<total) share='>99.9%';
      const b=button(main,'',()=>selectCategory(id));
      const text=node(b,'span');
      node(text,'bdi','',names(id));
      text.append(' · ');
      node(text,'bdi','',share).dir='ltr';
      b.classList.add('slice-label');
      const color=palette[i%palette.length];
      b.style.setProperty('--bar',color);
      stops.push(color+' '+edge+'% '+(edge+percent)+'%');
      edge+=percent;
      b.setAttribute('aria-label',names(id)+' · '+fmt(value)+' · '+share);
      b.title=names(id)+' · '+fmt(value);
      b.dataset.value=fmt(value);
      b.onmouseenter=b.onfocus=()=>center.textContent=b.dataset.value;
      b.onmouseleave=b.onblur=()=>center.textContent=main.querySelector('.slice-label:focus')?.dataset.value || fmt(total);
    }
    ring.style.backgroundImage='conic-gradient('+stops.join(',')+')';
    table(main,[tr('Category','الفئة'),tr('Spent','المصروف')],groups.map(([id,v])=>[names(id),fmt(v)]));
  }
  function selectCategory(id){
    if(category!==id){
      category=id;
      renderTrend();
    }
    filters.querySelector('[aria-pressed=true]').focus();
  }

  function setPeriod(n){
    period=n;
    for(const b of ranges.children)b.setAttribute('aria-pressed',Number(b.dataset.period)===period);
    renderTrend();
    const series=timeline.slice(-period).map(([,m])=>m?m.slice(0,3):[null,null,null]);
    plot(monthly,monthLabels.slice(-period),series,[tr('Income','الدخل'),expense,tr('Savings','التحويش')],[income,expenseColor,savings]);
  }

  function renderTrend(){
    for(const b of filters.children){
      const pressed=String(b.dataset.category===category);
      if(b.getAttribute('aria-pressed')!==pressed)b.setAttribute('aria-pressed',pressed);
    }
    const series=timeline.slice(-period).map(([,m])=>[m?(category?m[3][category]??0:m[1]):null]);
    plot(trend,monthLabels.slice(-period),series,[category?names(category):expense],[expenseColor],true);
    const latest=series.at(-1)[0],prior=series.at(-2)?.[0];
    const gap=prior==null?noData:fmt(Math.abs(latest-prior))+(latest>prior?tr(' more',' زيادة'):latest<prior?tr(' less',' أقل'):tr(' change',' فرق'));
    insight.textContent=(category?names(category):expense)+' · '+fmt(latest)+' · '+tr('vs. previous month: ','مقارنة بالشهر اللي فات: ')+gap+
      (monthKey===current?tr(' · * Month to date',' · * لحد النهارده'):'')+
      (groups.length?tr(' · Largest category: ',' · أكبر فئة: ')+names(groups[0][0]):'');
  }

  function activeGoals(){
    const progress=card(tr('Reserves used and active goals','استهلاك المبالغ المحجوزة وأهدافك الحالية'));
    const progressRows=[];
    for(const [type,name,value,target] of bars){
      const title=(type==='Goal'?tr('Goal','هدف'):tr('Reserve','محجوز'))+' · '+(root.hasAttribute('data-tour')?window.masrofyText(name):name);
      const pct=Math.floor(value*100/target);
      const line=button(progress,title+' · ',()=>{
        detail.hidden=!detail.hidden;
        line.setAttribute('aria-expanded',String(!detail.hidden));
      });
      node(line,'bdi','',pct+'%').dir='ltr';
      line.className='meter-label';
      line.style.setProperty('--bar',type==='Goal'?savings:'var(--c1)');
      line.title=fmt(value)+' / '+fmt(target);
      line.style.setProperty('--pct',pct+'%');
      const detail=node(progress,'p','muted',line.title);
      detail.id='progress-detail-'+progressRows.length;
      detail.hidden=true;
      line.setAttribute('aria-controls',detail.id);
      line.setAttribute('aria-expanded','false');
      progressRows.push([title,fmt(value),fmt(target)]);
    }
    if(!bars.length) return node(progress,'p','muted',tr('No reserves or active goals.','مفيش مبالغ محجوزة أو أهداف حالية.'));
    table(progress,[tr('Name','الاسم'),tr('Used or saved','المصروف أو المتحوّش'),tr('Planned','المخطط')],progressRows);
  }
  function dailySpending(){
    const day=card(tr('Daily spending vs. guide','المصروف اليومي مقارنة بالحد المقترح'));
    day.classList.add('daily-graph');
    node(day,'p','muted',tr('Excludes reserve coverage. ≈ marks an estimated guide.','المبالغ المغطاة من الحجز مش محسوبة. ≈ معناها إن الحد تقديري.'));
    const dates=daily.map(([iso,,,estimated])=>{
      const suffix=estimated?' ≈':'';
      return [fullDay.format(new Date(iso+'T12:00:00'))+suffix,iso.slice(-2)+suffix];
    });
    plot(day,dates,daily.map(d=>d.slice(1,3)),[tr('Spent','المصروف'),tr('Original guide','الحد الأصلي')],[expenseColor,'var(--c1)']);
  }
  function plot(card,dates,series,titles,colors,line=false){
    // Category changes affect only the trend. Keep figures open across data updates.
    const body=card.querySelector('.plot-data') || node(card,'div','plot-data');
    const expanded=body.querySelector('details')?.open;
    body.querySelectorAll('.plot-wrap,.figure-scroll').forEach(el=>columns.unobserve(el));
    body.replaceChildren();
    const legend=node(body,'div','plot-legend');
    titles.forEach((t,i)=>node(legend,'span','',t).style.setProperty('--bar',colors[i]));
    const tip=node(body,'output','plot-tip');
    tip.setAttribute('aria-live','off');
    if (series.some(row=>row[0]===null)) node(legend,'small','missing','— '+noData);
    const peak=Math.max(0,...series.flat().filter(Number.isFinite));
    // Round only the axis ceiling. Keep tick marks at whole piastres.
    const step=10**Math.max(0,Math.floor(Math.log10(peak || 1))-1);
    const max=peak ? Math.ceil(peak/step)*step : 100;
    const frame=node(body,'div','plot-frame');
    frame.dir='ltr';
    const scale=node(frame,'div','plot-scale');
    scale.setAttribute('aria-hidden','true');
    for (const value of (max%2 ? [max, 0] : [max, max/2, 0])) {
      node(scale,'span','',amount(value));
    }
    const wrap=node(frame,'div','plot-wrap');
    const grid=node(wrap,'div','plot');
    grid.setAttribute('role','group');
    grid.setAttribute('aria-label',card.querySelector('h3').textContent+' · '+tr('Use left and right arrows to explore values','اتنقل بين القيم بالسهم اليمين والشمال'));
    let active;
    const points=[];
    const coords=[];
    const rows=[];
    series.forEach((values,i)=>{
      const missing=values[0]===null;
      const [label,short]=dates[i];
      const text=label+' · '+(missing?noData:values.map((v,j)=>titles[j]+' '+fmt(v)).join(' · '));
      const point=button(grid,'',()=>tip.textContent=text);
      points.push(point);
      point.className='plot-point';
      point.title=text;
      point.setAttribute('aria-label',text);
      point.tabIndex=i===series.length-1 ? 0 : -1;
      point.onmouseenter=point.onclick;
      point.onmouseleave=()=>tip.textContent=active.title;
      point.onfocus=()=>{
        active.tabIndex=-1;
        active=point;
        point.tabIndex=0;
        tip.textContent=text;
      };
      point.onkeydown=event=>{
        if (event.key==='Home'||event.key==='End') {
          event.preventDefault();
          points[event.key==='Home'?0:series.length-1].focus();
          return;
        }
        const delta=event.key==='ArrowRight'?1:event.key==='ArrowLeft'?-1:0;
        if (!delta) return;
        event.preventDefault();
        points[i+delta]?.focus();
      };
      node(point,'small','',short).dir=ar?'rtl':'ltr';
      if(missing)node(point,'span','gap-marker','—');
      else values.forEach((v,j)=>{
        const bar=node(point,'i',line?'dot':'column');
        if (!line && v>0) bar.classList.add('positive');
        bar.style.background=colors[j];
        bar.style.setProperty('--y',(v/max*100)+'%');
      });
      coords.push(missing?null:[(i+.5)*100/series.length,100-values[0]/max*100]);
      rows.push([label,...values.map(v=>v==null?noData:fmt(v))]);
      if(i===series.length-1){
        active=point;
        tip.textContent=text;
      }
    });
    if(line){
      const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');
      svg.setAttribute('aria-hidden','true');
      svg.setAttribute('viewBox','0 0 100 100');
      svg.setAttribute('preserveAspectRatio','none');
      const path=document.createElementNS(ns,'path');
      path.setAttribute('d',coords.map((point,i)=>point?((coords[i-1]?'L':'M')+point.join(',')):'').join(' '));
      path.setAttribute('stroke',colors[0]);path.setAttribute('stroke-width','3');path.setAttribute('vector-effect','non-scaling-stroke');path.setAttribute('fill','none');
      svg.append(path);grid.append(svg);
    }
    node(body,'small','scroll-hint muted',tr('Scroll or use the arrow keys for more dates.','اسحب أو استخدم الأسهم عشان تشوف تواريخ تانية.')).hidden=true;
    columns.observe(wrap);
    table(body,[tr('Period','الفترة'),...titles],rows);
    if(expanded)body.querySelector('details').open=true;
  }
  // Build fixed sections once. Reuse localized labels for both monthly plots.
  const monthLabels=timeline.map(([month])=>{
    const suffix=month===current?' *':'';
    const name=monthName.format(new Date(month+'-01T12:00:00'));
    return [name+' '+month.slice(0,4)+suffix,name+suffix];
  });
  distribution();
  const trend=card(tr('Spending trend','تغيّر المصاريف'));
  const filters=node(trend,'div','actions series-selector');
  filters.setAttribute('role','group');
  filters.setAttribute('aria-label',tr('Filter by category','فلتر حسب الفئة'));
  for(const id of ['',...Object.keys(labels)]){
    const b=button(filters,id?names(id):tr('All categories','كل الفئات'),()=>selectCategory(id));
    b.dataset.category=id;
  }
  const monthly=card(tr('Monthly comparison','مقارنة الشهور'),true);
  setPeriod(period);
  activeGoals();
  dailySpending();
})();
