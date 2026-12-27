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
  // At enlarged text sizes, keep the whole focused link in the scrollable dock.
  nav.addEventListener('focusin', event => {
    if (nav.scrollWidth > nav.clientWidth) event.target.scrollIntoView({inline:'nearest',block:'nearest'});
  });
  compact.addEventListener('change',arrange);
  arrange();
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
document.querySelectorAll('form[action="/tools/skip"],form[action="/tools/stop"]').forEach(form => {
  const question = form.matches('[action="/tools/skip"]')
    ? 'Skip this entry? It will leave the pending list without changing your balance.'
    : 'Stop future entries? Pending entries will still be available.';
  form.addEventListener('submit', event => {
    if (!confirm(window.masrofyText(question))) event.preventDefault();
  });
});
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
$('#reserve-key')?.addEventListener('change', event => {
  const option = event.target.selectedOptions[0];
  $('#reserve-status').textContent = window.masrofyText(option.dataset.hint);
});
// Use the server's decimal grammar for both previews. Empty input shows the calculator baseline.
function previewPiastres(field) {
  const match=/^([0-9]{1,8})(?:\.([0-9]{1,2}))?$/.exec(field.value.trim());
  const value=match ? Number(match[1])*100 + Number((match[2] || '').padEnd(2,'0')) : 0;
  const invalid=field.validity.badInput || (field.value!=='' && value===0);
  field.setCustomValidity(invalid ? window.masrofyText('Enter a positive amount with up to 8 whole digits and 2 decimals.') : '');
  return invalid ? null : value;
}
function formatAmount(piastres) {
  return (piastres/100).toLocaleString('en-US',{
    minimumFractionDigits:piastres%100 ? 2 : 0,maximumFractionDigits:2
  });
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
    const egp=n=>formatAmount(n)+' EGP';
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
  const kind = $('#history-kind');
  const from = $('#history-from'), to = $('#history-to');
  const minimum = $('#history-min'), maximum = $('#history-max');
  const ranges = [from,to,minimum,maximum];
  const reset = $('#reset-history-filters');
  const error = $('#filter-error');
  const results = transactions.querySelector('.ledger-results');
  const toggle = $('#toggle-history');
  const extra = $('#extra-history');
  const expanded = show => {
    extra.hidden = !show;
    toggle.setAttribute('aria-expanded',String(show));
  };
  let preference;
  try { preference = sessionStorage.getItem('masrofy.filters'); } catch {}
  const compact = matchMedia('(max-width:950px), (max-height:680px)');
  const defaultLayout = () => {
    if (!preference && !extra.contains(document.activeElement)) expanded(!compact.matches);
  };
  if (preference) expanded(preference === 'open');
  else defaultLayout();
  compact.addEventListener('change',defaultLayout);
  toggle.onclick = () => {
    expanded(extra.hidden);
    preference = extra.hidden ? 'compact' : 'open';
    try { sessionStorage.setItem('masrofy.filters',preference); } catch {}
  };
  // Do not round an invalid amount into a different filter or report a false empty month.
  function rangeError() {
    const dates = [from,to].filter(field=>!field.validity.valid);
    if (dates.length) return [dates,'Enter a valid date.'];
    if (from.value && to.value && from.valueAsNumber > to.valueAsNumber)
      return [[from,to],'From date cannot be after to date.'];
    const amounts = [minimum,maximum].filter(field=>!field.validity.valid || /e|\.\d{3}/i.test(field.value));
    if (amounts.length) return [amounts,'Enter a non-negative amount with up to two decimal places.'];
    if (minimum.valueAsNumber > maximum.valueAsNumber)
      return [[minimum,maximum],'Minimum amount cannot exceed maximum amount.'];
    return [[], ''];
  }
  const applyFilter = () => {
    const query = search.value.trim().toLowerCase();
    const [invalid,message] = rangeError();
    for (const field of ranges) {
      if (invalid.includes(field)) {
        field.setAttribute('aria-invalid','true');
        field.setAttribute('aria-describedby',error.id);
      } else {
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
      }
    }
    error.hidden = !message;
    const explanation = window.masrofyText(message);
    if (error.textContent !== explanation) error.textContent = explanation;
    results.hidden = !!message;
    clearSearch.hidden = !search.value;
    const active = ranges.filter(field=>field.value || !field.validity.valid).length;
    $('#filter-total').hidden = !active;
    $('#filter-total').textContent = String(active);
    const category = filter.value, type = kind.value;
    const filtered = active || query || category || type;
    const count = $('#match-count');
    if (message) {
      count.textContent = '';
      reset.hidden = false;
      return;
    }
    const start = from.value, end = to.value;
    const min = minimum.value ? Math.round(minimum.valueAsNumber*100) : 0;
    const max = maximum.value ? Math.round(maximum.valueAsNumber*100) : Infinity;
    let visible = 0;
    for (const row of rows) {
      const categoryMatches = !category || row.dataset.category === category;
      const noteMatches = !query || (row.dataset.note || '').toLowerCase().includes(query);
      const amount = Number(row.dataset.amount);
      const historyMatches = (!type || row.dataset.kind===type) && (!start || row.dataset.date>=start) &&
        (!end || row.dataset.date<=end) && amount>=min && amount<=max;
      const matches = categoryMatches && noteMatches && historyMatches;
      const hidden = !matches;
      if (row.hidden !== hidden) row.hidden = hidden;
      if (matches) visible++;
    }
    count.textContent = rows.length && filtered
      ? `Showing ${visible} of ${rows.length} ${rows.length === 1 ? 'entry' : 'entries'}` : '';
    const noMatches = rows.length > 0 && !visible;
    // The empty result already offers a keyboard-accessible clear action.
    reset.hidden = !filtered || noMatches;
    $('#none').hidden = !noMatches;
    transactions.querySelector('.rows').hidden = noMatches;
  };
  search.oninput = applyFilter;
  filter.onchange = applyFilter;
  [kind,...ranges].forEach(field=>field.addEventListener('input',applyFilter));
  // History navigation can restore controls after load without firing input events.
  window.addEventListener('pageshow',applyFilter);
  clearSearch.onclick = () => {
    search.value = '';
    applyFilter();
    search.focus();
  };
  const clearFilters = () => {
    search.value = '';
    filter.value = '';
    [kind,...ranges].forEach(field=>field.value='');
    applyFilter();
    filter.focus();
  };
  $('#clear-filter').onclick = clearFilters;
  reset.addEventListener('click',clearFilters);
}
$('#print-report')?.addEventListener('click', () => window.print());
const tableRegion = $('.table-responsive');
if (tableRegion) {
  const updateTabStop = () => {
    const wide = tableRegion.scrollWidth > tableRegion.clientWidth;
    tableRegion.tabIndex = wide || tableRegion.scrollHeight > tableRegion.clientHeight ? 0 : -1;
    $('#expense-scroll').hidden = !wide;
    if (wide) tableRegion.setAttribute('aria-describedby','expense-scroll');
    else tableRegion.removeAttribute('aria-describedby');
  };
  const resize = new ResizeObserver(updateTabStop);
  resize.observe(tableRegion);
  resize.observe(tableRegion.querySelector('table'));
  updateTabStop();
}
const form = $('#calculator');
if (form) {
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
    form.category.selectedIndex = [...form.category.options].findIndex(option=>!option.disabled);
    form.category.setCustomValidity('');
    show();
  });
}

// Report rings read the current theme's category palette.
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
if ($('#insights')) {
  new MutationObserver(() => {
    document.querySelectorAll('#insights .ring').forEach(ring => {
      paintDonut(ring,ring.closest('section').querySelectorAll('[data-share]'));
    });
  }).observe(root,{attributes:true,attributeFilter:['data-bs-theme']});
}
document.querySelectorAll('.stat strong').forEach(value => {
  if (value.firstChild.textContent.trim().length > 7) value.closest('.stat').classList.add('large-stat');
});

// A delayed indicator avoids flashing on quick responses. Never change submitted fields.
let pending;
function clearPending() {
  if (!pending) return;
  clearTimeout(pending.timer);
  pending.form.removeAttribute('aria-busy');
  pending = null;
  root.removeAttribute('aria-busy');
}
document.addEventListener('submit', event => {
  const form = event.target;
  if (event.defaultPrevented || form.action.endsWith('/settings/export')) return;
  clearPending();
  pending = {form};
  pending.timer = setTimeout(() => {
    root.setAttribute('aria-busy','true');
    form.setAttribute('aria-busy','true');
    // A stopped navigation can leave this document active without another pageshow.
    pending.timer = setTimeout(clearPending, 15000);
  }, 220);
});
window.addEventListener('pageshow',clearPending);
window.navigation?.addEventListener('navigate', event => {
  // A retry can abort its predecessor after the new submit event.
  const submission = pending;
  if (submission) event.signal.addEventListener('abort', () => {
    if (pending === submission) clearPending();
  }, {once:true});
});
document.addEventListener('input',clearPending);
