<div class="rows">
@forelse($rows as $row)
@php($isIncome=$row->category->kind==='income')
@php($label=$row->note!==null && $row->note!=='' ? $row->note : $row->category->name)
<div class="item" data-category="{{ $row->category_id }}" @if($page==='transactions') data-note="{{ $row->note ?? '' }}" @endif>
<i class="disc bi bi-{{ \App\Models\Category::ICONS[$row->category->name] ?? 'tag' }}"></i>
<div class="flex-grow-1"><b @if($row->note!==null || $row->category->user_id) translate="no" @endif>{{ $label }}</b>
<small><span @if($row->category->user_id) translate="no" @endif>{{ $row->category->name }}</span> · {{ date('j M',strtotime($row->entry_date)) }}{{ $row->uses_reserve?' · Reserve':'' }}</small></div>
<div class="amount">
<b class="{{ $isIncome?'positive':'' }}">{{ $isIncome?'+':'−' }}{{ $money($row->amount_piastres) }} EGP</b>
@if($page==='transactions')<a class="plain" aria-label="Edit {{ $label }}" href="/entry?id={{ $row->id }}"><i class="bi bi-pencil"></i></a>@endif
</div>
</div>
@empty<p class="empty">Nothing recorded this month. <a href="/entry">Add a transaction</a></p>@endforelse
</div>
