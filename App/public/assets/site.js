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
document.querySelectorAll('[data-open]').forEach(btn => btn.onclick = () => {
  document.getElementById(btn.dataset.open).showModal();
});
document.querySelectorAll('[data-close]').forEach(btn => btn.onclick = () => btn.closest('dialog').close());
if ($('.remove')) $('.remove').onsubmit = () => confirm('Delete this transaction and update the budget?');
if ($('#kind') && $('#reserve')) {
  const toggle = () => {
    const income = $('#kind').selectedOptions[0].dataset.kind === 'income';
    $('#reserve').hidden = income;
    if (income) $('#reserve input').checked = false;
  };
  $('#kind').onchange = toggle;
  toggle();
}
if ($('#filter')) $('#filter').onchange = e => {
  const category = e.target.value;
  const rows = document.querySelectorAll('[data-category]');
  let visible = 0;
  for (const row of rows) {
    row.hidden = !!category && row.dataset.category !== category;
    if (!row.hidden) visible++;
  }
  $('#none').hidden = visible > 0 || !rows.length;
};
const form = $('#calculator');
if (form) {
  const money = p => (p/100).toLocaleString('en-US',{maximumFractionDigits:2}) + ' EGP';
  const show = () => {
    const days = Number(form.dataset.days);
    const amount = Math.round((Number(form.amount.value)||0)*100);
    const left = Number(form.dataset.free)-amount;
    const cash = Number(form.dataset.cash)-amount;
    const result = form.querySelector('.result');
    result.replaceChildren();
    function line(label,value) {
      const row = document.createElement('div');
      row.className = 'line';
      const number = document.createElement('b');
      number.textContent = money(value);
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
      const reserve = Math.max(0,Number(form.dataset.cash)-Number(form.dataset.free));
      if (reserve) line('Reserve shortfall',Math.min(reserve,-left));
      if (cash<0) line('Cash shortfall',-cash);
    }
    form.ack.closest('label').hidden = left>=0;
    form.ack.required = left<0;
    form.ack.checked = false;
  };
  form.amount.oninput = show;
  show();
}
