@extends('layout')
@section('title','Reports')
@section('heading','Monthly report')
@section('actions')
<form method="get" class="actions"><select name="month" aria-label="Month">@foreach($months as $m)<option @selected($month===$m->month_start) value="{{ $m->month_start }}">{{ date('F Y',strtotime($m->month_start)) }}</option>@endforeach</select><button class="secondary">Show</button></form>
@endsection
@section('content')
<div class="grid2">
<section class="panel"><h2>Expenses by category</h2>
<p class="muted mt-2">Share of {{ $money($summary['expenses']) }} EGP spent</p>
@forelse($entries->where('category.kind','expense')->groupBy('category.name')->sortByDesc(fn($group)=>$group->sum('amount_piastres')) as $name=>$group)
@php($subtotal=$group->sum('amount_piastres'))
<div class="goal"><div class="between"><b>{{ $name }}</b><span>{{ $money($subtotal) }} EGP</span></div>
<div class="track"><div style="width:{{ 100*$subtotal/$summary['expenses'] }}%"></div></div></div>
@empty<p class="empty">No expenses recorded for this month.</p>@endforelse
</section>
<section class="panel"><h2>Budget breakdown</h2>
@foreach(['Opening cash'=>$plan->opening_piastres,'Income'=>$summary['income'],'Expenses'=>-$summary['expenses'],'Savings'=>-$summary['saved'],'Monthly balance'=>$summary['cash'],'Reserve remaining'=>-$summary['reserve'],'Available to spend'=>$summary['free']] as $name=>$value)
<div class="line">{{ $name }}<b>{{ $money($value) }} EGP</b></div>@endforeach
</section></div>
<section class="panel mt-4"><h2>Expense details</h2>
<div class="table-responsive"><table class="table align-middle mt-3"><thead><tr><th>Date</th><th>Category</th><th>Description</th><th class="text-end">EGP</th></tr></thead><tbody>
@foreach($entries->where('category.kind','expense') as $row)<tr><td>{{ $row->entry_date }}</td><td>{{ $row->category->name }}</td><td>{{ $row->note }}</td><td class="text-end">{{ $money($row->amount_piastres) }}</td></tr>@endforeach
</tbody></table></div></section>
@endsection
