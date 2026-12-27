'use strict';
const $ = s => document.querySelector(s);
const themeButton = $('.theme-toggle');
const root = document.documentElement;
function applyTheme(dark) {
  root.dataset.bsTheme = dark ? 'dark' : 'light';
  themeButton.setAttribute('aria-pressed', String(dark));
  themeButton.title = dark ? 'Switch to light mode' : 'Switch to dark mode';
}
applyTheme(root.dataset.bsTheme === 'dark');
themeButton.addEventListener('click', () => {
  applyTheme(root.dataset.bsTheme !== 'dark');
  try { localStorage.setItem('masrofy.theme', root.dataset.bsTheme); } catch {}
});
window.addEventListener('storage', e => {
  if (e.key === 'masrofy.theme') applyTheme(e.newValue === 'dark');
});
// Keep the compact header's second row last in the keyboard reading order.
const nav = $('header nav');
if (nav) {
  const compact = matchMedia('(max-width:950px)');
  const top = nav.parentElement;
  const arrange = () => {
    const before = compact.matches ? null : $('.top > .account');
    if (nav.nextElementSibling === before) return;
    const focused = nav.querySelector(':focus');
    top.insertBefore(nav,before);
    focused?.focus({preventScroll:true});
  };
  compact.addEventListener('change',arrange);
  arrange();
}
// On a phone, keep the purchase actions next to the balance they affect.
const overview = $('.overview-summary');
if (overview) {
  const phone = matchMedia('(max-width:759px)');
  const buttons = $('#page-buttons');
  const totals = overview.querySelector('.stats');
  const arrangeSummary = () => {
    const focused = buttons.querySelector(':focus');
    if (phone.matches) overview.querySelector('.hero').after(buttons,totals);
    else {
      $('.heading').append(buttons);
      overview.append(totals);
    }
    focused?.focus({preventScroll:true});
  };
  arrangeSummary();
  phone.addEventListener('change',arrangeSummary);
}
document.querySelectorAll('[data-open]').forEach(btn => btn.onclick = () => {
  document.getElementById(btn.dataset.open).showModal();
});
document.querySelectorAll('[data-close]').forEach(btn => btn.onclick = () => btn.closest('dialog').close());
document.querySelectorAll('[data-error]').forEach(link => link.onclick = event => {
  const field = document.getElementById(link.hash.slice(1));
  if (!field) return;
  event.preventDefault();
  const history = field.closest('details');
  if (history) history.open = true;
  const dialog = field.closest('dialog');
  if (dialog && !dialog.open) dialog.showModal();
  field.focus();
  field.scrollIntoView({block:'center'});
});
if ($('.remove')) $('.remove').onsubmit = () => $('#delete_shortfall')?.checked || confirm(window.masrofyText('Delete this transaction and update the budget?'));
if ($('#kind') && $('#reserve')) {
  const toggle = () => {
    const income = $('#kind').selectedOptions[0].dataset.kind === 'income';
    $('#reserve').hidden = income;
    if (income) $('#use-reserve').checked = false;
  };
  $('#kind').onchange = toggle;
  toggle();
}
// Only the server can request confirmation. A changed transaction needs a new review.
function clearAcknowledgement(event) {
  if (!['amount','category','date','note','reserve','opening','label','rollover','reserve_key'].includes(event.target.name) && !event.target.name?.startsWith('slots[')) return;
  const ack = event.currentTarget.querySelector('input[name=ack]:enabled');
  if (ack) {
    ack.checked = false;
    ack.disabled = true;
    event.currentTarget.querySelectorAll('[name=reviewed_shortfall],[name=review]').forEach(field=>field.disabled=true);
    ack.closest('label').hidden = true;
    document.getElementById(ack.getAttribute('aria-describedby')).closest('.alert').hidden = true;
  }
}
document.querySelectorAll('#entry,#calculator,#monthly-plan').forEach(transaction => {
  transaction.addEventListener('input',clearAcknowledgement);
  transaction.addEventListener('change',clearAcknowledgement);
});
if ($('#add-slot')) {
  const list=$('#extra-slots');
  const add=$('#add-slot');
  const updateLimit=()=>add.disabled=list.childElementCount>=Number(list.dataset.max);
  const refresh=()=>{
    updateLimit();
    $('#reserve').dispatchEvent(new Event('input',{bubbles:true}));
  };
  updateLimit();
  add.onclick=()=>{
    if (add.disabled) return;
    const clone=$('#slot-template').content.cloneNode(true);
    const key='r'+crypto.randomUUID();
    clone.querySelectorAll('input').forEach(input=>input.name=input.name.replace('ROWKEY',key));
    list.append(clone);
    list.lastElementChild.querySelector('input').focus();
    refresh();
  };
  list.onclick=e=>{
    if (!e.target.closest('[data-remove-slot]')) return;
    e.target.closest('.extra-slot').remove();
    refresh();
    add.focus();
  };
}
if ($('#reserve-key')) $('#reserve-key').onchange=e=>{
  const left=e.target.selectedOptions[0].dataset.left;
  $('#reserve-hint').textContent='EGP '+left+' remains. Any amount above this will reduce your available spending money.';
};
// Use the server's decimal grammar for both previews. Empty input shows the calculator baseline.
function previewPiastres(field) {
  const match=/^([0-9]{1,8})(?:\.([0-9]{1,2}))?$/.exec(field.value.trim());
  const value=match ? Number(match[1])*100 + Number((match[2] || '').padEnd(2,'0')) : 0;
  const invalid=field.validity.badInput || (field.value!=='' && value===0);
  field.setCustomValidity(invalid ? window.masrofyText('Enter a positive amount with up to 8 whole digits and 2 decimals.') : '');
  return invalid ? null : value;
}
document.querySelectorAll('.contribution').forEach(f=>{
  const result=f.nextElementSibling;
  f.oninput=()=>{
    const value=previewPiastres(f.amount);
    if (value===null) {
      result.textContent=f.amount.validationMessage;
      return;
    }
    const free=Number(f.dataset.free)-value;
    const egp=n=>(n/100).toLocaleString('en-US',{maximumFractionDigits:2})+' EGP';
    result.textContent=!value || !f.amount.validity.valid?'':free<0 || value>Number(f.dataset.limit)
      ?'Above your available money or remaining target.'
      :'After saving: '+egp(free)+' available · '+egp(Math.floor(free/Number(f.dataset.days)))+' / day';
  };
  f.oninput();
});
if ($('#rollover')) {
  const updateSource = () => {
    const carry = $('#rollover').value === 'carry';
    $('#opening-label').hidden = $('#opening-hint').hidden = $('#opening').disabled = carry;
    $('#opening').required = !carry;
  };
  $('#rollover').addEventListener('change',updateSource);
  updateSource();
}
const transactions = $('#transactions');
if (transactions) {
  const filter = $('#filter');
  const search = $('#note-search');
  const clearSearch = $('#clear-search');
  const rows = transactions.querySelectorAll('.item[data-category]');
  const fields = ['history-kind','history-from','history-to','history-min','history-max'].map(id=>document.getElementById(id)).filter(Boolean);
  const toggle = $('#toggle-history');
  const extra = $('#extra-history');
  const expanded = show => {
    extra.hidden = !show;
    toggle.setAttribute('aria-expanded',String(show));
  };
  try { expanded(sessionStorage.getItem('masrofy.filters') !== 'compact'); } catch {}
  toggle.onclick = () => {
    expanded(extra.hidden);
    try { sessionStorage.setItem('masrofy.filters',extra.hidden ? 'compact' : 'open'); } catch {}
  };
  const fieldValue = id => document.getElementById(id)?.value || '';
  const piastres = value => value === '' ? null : Math.round(Number(value)*100);
  const applyFilter = () => {
    const query = search.value.trim().toLowerCase();
    const kind = fieldValue('history-kind');
    const from = fieldValue('history-from');
    const to = fieldValue('history-to');
    const minimum = piastres(fieldValue('history-min'));
    const maximum = piastres(fieldValue('history-max'));
    let visible = 0;
    for (const row of rows) {
      const categoryMatches = !filter.value || row.dataset.category === filter.value;
      const noteMatches = !query || (row.dataset.note || '').toLowerCase().includes(query);
      const amount = Number(row.dataset.amount);
      const historyMatches = (!kind || row.dataset.kind===kind) && (!from || row.dataset.date>=from) &&
        (!to || row.dataset.date<=to) && (minimum===null || amount>=minimum) && (maximum===null || amount<=maximum);
      row.hidden = !(categoryMatches && noteMatches && historyMatches);
      if (!row.hidden) visible++;
    }
    clearSearch.hidden = !search.value;
    const active = fields.slice(1).filter(field=>field.value).length;
    $('#filter-total').hidden = !active;
    $('#filter-total').textContent = String(active);
    $('#reset-history-filters').disabled = !active && !query && !filter.value && !kind;
    $('#match-count').textContent = rows.length && (query || filter.value || fields.some(field=>field.value))
      ? `Showing ${visible} of ${rows.length} ${rows.length === 1 ? 'entry' : 'entries'}` : '';
    const noMatches = rows.length > 0 && !visible;
    $('#none').hidden = !noMatches;
    transactions.querySelector('.rows').hidden = noMatches;
  };
  search.oninput = applyFilter;
  filter.onchange = applyFilter;
  fields.forEach(field=>field.addEventListener('input',applyFilter));
  applyFilter();
  clearSearch.onclick = () => {
    search.value = '';
    applyFilter();
    search.focus();
  };
  const clearFilters = () => {
    search.value = '';
    filter.value = '';
    fields.forEach(field=>field.value='');
    applyFilter();
    filter.focus();
  };
  $('#clear-filter').onclick = clearFilters;
  $('#reset-history-filters')?.addEventListener('click',clearFilters);
}
$('#print-report')?.addEventListener('click', () => window.print());
const tableRegion = $('.table-responsive');
if (tableRegion) {
  const updateTabStop = () => {
    tableRegion.tabIndex = tableRegion.scrollWidth > tableRegion.clientWidth || tableRegion.scrollHeight > tableRegion.clientHeight ? 0 : -1;
  };
  const resize = new ResizeObserver(updateTabStop);
  resize.observe(tableRegion);
  resize.observe(tableRegion.querySelector('table'));
  updateTabStop();
}
const form = $('#calculator');
if (form) {
  const formatAmount = p => (p/100).toLocaleString('en-US',{
    minimumFractionDigits:p%100 ? 2 : 0,maximumFractionDigits:2
  });
  const show = () => {
    const result = form.querySelector('.result');
    result.replaceChildren();
    result.classList.remove('review');
    const amount=previewPiastres(form.amount);
    if (amount===null) {
      result.textContent=form.amount.validationMessage;
      return;
    }
    const days = Number(form.dataset.days);
    const left = Number(form.dataset.free)-amount;
    const cash = Number(form.dataset.cash)-amount;
    function line(label,value) {
      const row = document.createElement('div');
      row.className = 'line';
      const number = document.createElement('b');
      const amount = document.createElement('bdi');
      amount.dir = 'ltr';
      amount.textContent = formatAmount(value);
      number.append(amount,' EGP');
      row.append(label,number);
      result.append(row);
    }
    line('Available after purchase',left);
    line(days===1?'Left for today':'Per day including today',Math.floor(Math.max(0,left)/days));
    if (days>1) line('Per day from tomorrow',Math.floor(Math.max(0,left)/(days-1)));
    const note = document.createElement('small');
    note.textContent = days===1?'Last day of the month.':'Tomorrow’s figure assumes no more spending today.';
    result.append(note);
    if (left<0) {
      result.classList.add('review');
      const reserve = Math.max(0,Number(form.dataset.cash)-Number(form.dataset.free));
      line('Total shortfall',-left);
      if (reserve) line('Reserve shortfall',Math.min(reserve,-left));
      if (cash<0) line('Cash shortfall',-cash);
    }
  };
  form.amount.oninput = show;
  show();
  const dialog = form.closest('dialog');
  // Chrome can move focus to browser chrome at either end of a modal.
  const first = dialog.querySelector('[data-close]');
  const last = form.querySelector('.primary');
  dialog.addEventListener('keydown',event => {
    if (event.key !== 'Tab') return;
    if (event.target === (event.shiftKey ? first : last)) {
      event.preventDefault();
      (event.shiftKey ? last : first).focus();
    }
  });
  const rejection = form.querySelector('.alert-danger');
  if (rejection) {
    $('[data-open="preview"]').focus();
    dialog.showModal();
    (rejection.querySelector('[data-error]') || rejection).focus();
  }
  dialog.addEventListener('close', () => {
    rejection?.remove();
    form.querySelector('input[name=ack]')?.closest('label').remove();
    form.querySelectorAll('[aria-invalid]').forEach(field => {
      field.removeAttribute('aria-invalid');
      field.removeAttribute('aria-describedby');
    });
    form.amount.value = form.note.value = '';
    form.category.selectedIndex = 0;
    show();
  });
}

// Reuse the category palette on both pages. Keep precise labels in the DOM.
function paintDonut(ring, slices) {
  let edge = 0;
  const stops = [...slices].map(slice => {
    const start = edge;
    edge += Number(slice.dataset.share);
    const gap = slices.length > 1 ? Math.min(.45, (edge-start)/5) : 0;
    const color = getComputedStyle(slice).getPropertyValue('--bar').trim();
    return color+' '+start+'% '+(edge-gap)+'%, var(--surface) '+(edge-gap)+'% '+edge+'%';
  });
  ring.style.backgroundImage = stops.length ? 'conic-gradient('+stops.join(',')+')' : '';
}
function drawDonuts() {
  document.querySelectorAll('.donut,.ring').forEach(ring => {
    paintDonut(ring,ring.closest('section').querySelectorAll('[data-share]'));
  });
}
drawDonuts();
new MutationObserver(drawDonuts).observe(root,{attributes:true,attributeFilter:['data-bs-theme']});
const spendingTotal = $('.donut b');
if (spendingTotal?.textContent.trim().length > 8) spendingTotal.closest('.donut').classList.add('long-total');
document.querySelectorAll('.stat strong').forEach(value => {
  if (value.firstChild.textContent.trim().length > 7) value.closest('.stat').classList.add('large-stat');
});

// A delayed indicator avoids flashing on quick responses. Never change submitted fields.
let pending;
document.addEventListener('submit', event => {
  const form = event.target;
  if (event.defaultPrevented || form.action.endsWith('/settings/export')) return;
  clearTimeout(pending);
  pending = setTimeout(() => {
    root.setAttribute('aria-busy','true');
    form.setAttribute('aria-busy','true');
  }, 220);
});
window.addEventListener('pageshow', () => {
  clearTimeout(pending);
  document.querySelectorAll('[aria-busy]').forEach(element=>element.removeAttribute('aria-busy'));
});
