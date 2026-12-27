// All amounts supplied to the report are integer piastres.
(()=>{
  const root=document.getElementById('insights');
  if(!root) return;
  const {history,labels,daily,bars,current,icons}=JSON.parse(document.getElementById('report-data').textContent);
  const ar=document.documentElement.lang==='ar';
  const tr=(en,eg)=>ar?eg:en;
  const fmt=v=>v==null?'—':(v/100).toLocaleString('en-US',{maximumFractionDigits:2})+tr(' EGP',' جنيه');
  const income='var(--c4)', expenseColor='var(--c3)', savings='var(--c2)';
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
    wrap.tabIndex=0;
    const grid=node(wrap,'div','figure-grid');
    grid.setAttribute('role','table');
    grid.setAttribute('aria-label',parent.querySelector('h3').textContent);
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
  const monthKey=Object.keys(history).at(-1);
  const names=id=>labels[id][1]?labels[id][0]:(window.masrofyText?.(labels[id][0])??labels[id][0]);
  const noData=tr('No plan','مفيش خطة');
  const opts=node(root,'div','between flex-wrap');
  node(opts,'h2','',tr('Spending insights','تحليل مصاريفك'));
  const ranges=node(opts,'div','actions');
  let period=6,category='';
  for(const n of [3,6,12]){
    const btn=button(ranges,n+tr(' months',' شهور'),()=>{period=n;render()});
    btn.dataset.period=n;
  }
  const insight=node(root,'p','result mt-3');
  const graphs=node(root,'div','graph-grid mt-3');
  insight.setAttribute('role','status');
  // Keep recent dates in view on layout changes without interfering with manual scrolling.
  const columns=new ResizeObserver(entries=>{
    for(const {target} of entries) {
      if(!target.contains(document.activeElement)) target.scrollLeft=target.scrollWidth;
    }
  });
  function render(){
    for(const b of ranges.children)b.setAttribute('aria-pressed',Number(b.dataset.period)===period);
    columns.disconnect();
    graphs.replaceChildren();
    const months=Object.entries(history).slice(-period);
    const selected=history[monthKey];
    const groups=Object.entries(selected[3]).sort((a,b)=>b[1]-a[1]);
    const total=selected[1];
    const main=card(tr('Where money went','فلوسك راحت فين؟'));
    const ring=node(main,'div','ring');
    if (fmt(total).split(' ')[0].length>8) ring.classList.add('long-total');
    const center=node(ring,'b','',fmt(total));
    for(const [id,value] of groups){
      const percent=100*value/total;
      const share=(percent<.1?'<0.1':percent>99.9&&value<total?'>99.9':percent.toFixed(1))+'%';
      const b=button(main,names(id)+' · '+share,()=>{category=id;render();graphs.querySelector('.series-selector [aria-pressed=true]')?.focus()});
      b.classList.add('slice-label');
      b.dataset.icon=icons[labels[id][0]] || 'tag';
      b.dataset.share=100*value/total;
      b.setAttribute('aria-label',names(id)+' · '+fmt(value)+' · '+share);
      b.title=names(id)+' · '+fmt(value);
      b.onmouseenter=b.onfocus=()=>center.textContent=fmt(value);
      b.onmouseleave=b.onblur=()=>center.textContent=fmt(total);
    }
    if(groups.length)paintDonut(ring,main.querySelectorAll('.slice-label'));
    else node(main,'p','muted',tr('No expenses this month.','مفيش مصاريف الشهر ده.'));
    table(main,[tr('Category','الفئة'),tr('Spent','المصروف')],groups.map(([id,v])=>[names(id),fmt(v)]));
    const trend=card(tr('Spending trend','تغيّر المصاريف'));
    const filters=node(trend,'div','actions series-selector');
    for(const id of ['',...Object.keys(labels)]){
      const b=button(filters,id?names(id):tr('All categories','كل الفئات'),()=>{
        category=id;render();graphs.querySelector('.series-selector [aria-pressed=true]').focus();
      });
      b.setAttribute('aria-pressed',category===id);
    }
    const series=months.map(([,m])=>[m?(category?m[3][category]??0:m[1]):null]);
    const monthLabels=months.map(([m])=>m+(m===current?' *':''));
    const expense=tr('Expenses','المصاريف');
    plot(trend,monthLabels,series,[expense],[expenseColor],true);
    const monthly=card(tr('Monthly comparison','مقارنة الشهور'),true);
    plot(monthly,monthLabels,months.map(([,m])=>m?m.slice(0,3):[null,null,null]),[tr('Income','الدخل'),expense,tr('Savings','التحويش')],[income,expenseColor,savings]);
    const progress=card(tr('Reserves used and active goals','استهلاك المبالغ المحجوزة وأهدافك الحالية'));
    const progressRows=[];
    for(const [type,name,value,target] of bars){
      const title=(type==='Goal'?tr('Goal','هدف'):tr('Reserve','محجوز'))+' · '+(root.hasAttribute('data-tour')?window.masrofyText(name):name);
      const pct=Math.floor(value*100/target);
      const line=button(progress,title+' · '+pct+'%',()=>{
        detail.hidden=!detail.hidden;
        line.setAttribute('aria-expanded',String(!detail.hidden));
      });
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
    if(!bars.length) node(progress,'p','muted',tr('No reserves or active goals.','مفيش مبالغ محجوزة أو أهداف حالية.'));
    table(progress,[tr('Name','الاسم'),tr('Used or saved','المصروف أو المتحوّش'),tr('Planned','المخطط')],progressRows);
    const day=card(tr('Daily spending vs. guide','المصروف اليومي مقارنة بالحد المقترح'));
    day.classList.add('daily-graph');
    node(day,'p','muted',tr('Excludes reserve coverage. ≈ marks an estimated guide.','المبالغ المغطاة من الحجز مش محسوبة. ≈ معناها إن الحد تقديري.'));
    plot(day,daily.map(d=>d[0].slice(-2)+(d[3]?' ≈':'')),daily.map(d=>d.slice(1,3)),[tr('Spent','المصروف'),tr('Original guide','الحد الأصلي')],[expenseColor,'var(--c1)']);
    const latest=series.at(-1)[0],prior=series.at(-2)?.[0];
    const gap=prior==null?noData:fmt(Math.abs(latest-prior))+(latest>prior?tr(' more',' زيادة'):latest<prior?tr(' less',' أقل'):tr(' change',' فرق'));
    insight.textContent=(category?names(category):expense)+' · '+fmt(latest)+' · '+tr('vs. previous month: ','مقارنة بالشهر اللي فات: ')+gap+
      (monthKey===current?tr(' · * Month to date',' · * لحد النهارده'):'')+
      (groups.length?tr(' · Largest category: ',' · أكبر فئة: ')+names(groups[0][0]):'');
  }
  function plot(card,labels,series,titles,colors,line=false){
    const legend=node(card,'div','plot-legend');
    titles.forEach((t,i)=>node(legend,'span','',t).style.setProperty('--bar',colors[i]));
    const tip=node(card,'output','plot-tip');
    if (series.some(row=>row[0]===null)) node(legend,'small','missing','— '+noData);
    const peak=Math.max(0,...series.flat().filter(Number.isFinite));
    // Round only the axis ceiling. Keep tick marks at whole piastres.
    const step=10**Math.max(0,Math.floor(Math.log10(peak || 1))-1);
    const max=peak ? Math.ceil(peak/step)*step : 100;
    const frame=node(card,'div','plot-frame');
    frame.dir='ltr';
    const scale=node(frame,'div','plot-scale');
    scale.setAttribute('aria-hidden','true');
    for (const value of (max%2 ? [max, 0] : [max, max/2, 0])) {
      node(scale,'span','',(value/100).toLocaleString('en-US',{maximumFractionDigits:2}));
    }
    const wrap=node(frame,'div','plot-wrap');
    const grid=node(wrap,'div','plot');
    grid.setAttribute('role','group');
    grid.setAttribute('aria-label',card.querySelector('h3').textContent+' · '+tr('Use left and right arrows to explore values','اتنقل بين القيم بالسهم اليمين والشمال'));
    const byDay=card.classList.contains('daily-graph');
    grid.style.minWidth=series.length*(byDay?36:56)+'px';
    const coords=[];
    const rows=[];
    series.forEach((values,i)=>{
      const missing=values[0]===null;
      const label=labels[i];
      const text=label+' · '+(missing?noData:values.map((v,j)=>titles[j]+' '+fmt(v)).join(' · '));
      const point=button(grid,'',()=>tip.textContent=text);
      point.className='plot-point';
      point.title=text;
      point.setAttribute('aria-label',text);
      point.tabIndex=i===series.length-1 ? 0 : -1;
      point.onmouseenter=point.onclick;
      point.onfocus=()=>{
        grid.querySelector('[tabindex="0"]').tabIndex=-1;
        point.tabIndex=0;
        tip.textContent=text;
      };
      point.onkeydown=event=>{
        if (event.key==='Home'||event.key==='End') {
          event.preventDefault();
          grid.querySelectorAll('button')[event.key==='Home'?0:series.length-1].focus();
          return;
        }
        const delta=event.key==='ArrowRight'?1:event.key==='ArrowLeft'?-1:0;
        if (!delta) return;
        event.preventDefault();
        grid.querySelectorAll('button')[i+delta]?.focus();
      };
      // Full dates remain in the accessible label, tooltip and figures table.
      const short=byDay ? label : new Intl.DateTimeFormat(ar?'ar-EG':'en',{month:'short'})
        .format(new Date(label.slice(0,7)+'-01T12:00:00'))+(label.endsWith('*')?' *':'');
      node(point,'small','',short);
      if(missing)node(point,'span','gap-marker','—');
      else values.forEach((v,j)=>{
        const bar=node(point,'i',line?'dot':'column');
        if (!line && v>0) bar.classList.add('positive');
        bar.style.background=colors[j];
        bar.style.setProperty('--y',(v/max*100)+'%');
      });
      coords.push(missing?null:[(i+.5)*100/series.length,100-values[0]/max*100]);
      rows.push([label,...values.map(v=>v==null?noData:fmt(v))]);
      if(i===series.length-1)tip.textContent=text;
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
    columns.observe(wrap);
    table(card,[tr('Period','الفترة'),...titles],rows);
  }
  render();
})();
