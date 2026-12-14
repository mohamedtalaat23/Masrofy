<div class="rows">
@forelse($rows as $row)
@php($isIncome=$row->category->kind==='income')
<div class="item" data-category="{{ $row->category_id }}">
<i class="disc bi bi-{{ \App\Models\Category::ICONS[$row->category->name] ?? 'tag' }}"></i>
<div class="flex-grow-1"><b>{{ $row->note ?: $row->category->name }}</b>
<small>{{ $row->category->name }} · {{ date('j M',strtotime($row->entry_date)) }}{{ $row->uses_reserve?' · Reserve':'' }}</small></div>
<b class="{{ $isIncome?'positive':'' }}">{{ $isIncome?'+':'−' }}{{ $money($row->amount_piastres) }} EGP</b>
@if($page==='transactions')<a class="plain" aria-label="Edit {{ $row->note ?: $row->category->name }}" href="/entry?id={{ $row->id }}"><i class="bi bi-pencil"></i></a>@endif
</div>
@empty<p class="empty">Nothing recorded this month. <a href="/entry">Add a transaction</a></p>@endforelse
</div>
