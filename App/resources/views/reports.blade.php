@extends('layout')
@section('title','Reports')
@section('heading'){{ date('F Y',strtotime($month)) }} — Monthly report (EGP)@endsection
@section('actions')
<button type="button" class="secondary" id="print-report"><i class="bi bi-printer" aria-hidden="true"></i>Print report</button>
<a class="secondary" id="export-csv" href="/reports?month={{ $month }}&amp;format=csv"><i class="bi bi-download" aria-hidden="true"></i>Export CSV</a>
<form method="get" class="actions"><select name="month" aria-label="Month">@foreach($months as $m)<option @selected($month===$m->month_start) value="{{ $m->month_start }}">{{ date('F Y',strtotime($m->month_start)) }}</option>@endforeach</select><button class="secondary">Show</button></form>
@endsection
@section('content')
<div class="grid2">
<section class="panel"><h2>Expenses by category</h2>
<p class="muted mt-2">Share of {{ $money($summary['expenses']) }} EGP spent</p>
@forelse($expenses->groupBy('category.name')->sortByDesc(fn($group)=>$group->sum('amount_piastres')) as $name=>$group)
@php($subtotal=$group->sum('amount_piastres'))
@php($share=100*$subtotal/$summary['expenses'])
@php($shareLabel=$share<0.1 ? '<0.1' : ($share>99.9 && $subtotal<$summary['expenses'] ? '>99.9' : round($share,1)))
<div class="goal"><div class="between"><b @if($group->first()->category->user_id) translate="no" @endif>{{ $name }} <span class="muted">{{ $shareLabel }}%</span></b><span class="amount">{{ $money($subtotal) }} EGP</span></div>
<div class="track"><div style="width:{{ $share }}%"></div></div></div>
@empty<p class="empty">No expenses recorded for this month.</p>@endforelse
</section>
<section class="panel"><h2>Budget breakdown</h2>
@foreach(['Opening cash'=>$plan->opening_piastres,'Income'=>$summary['income'],'Expenses'=>-$summary['expenses'],'Savings'=>-$summary['saved'],'Monthly balance'=>$summary['cash'],'Reserve remaining'=>-$summary['reserve'],'Available to spend'=>$summary['free']] as $name=>$value)
<div @class(['line','total'=>in_array($name,['Monthly balance','Available to spend'])])>{{ $name }}<b>{{ $money($value) }} EGP</b></div>@endforeach
@foreach($summary['slots'] as $slot)
@if($slot['amount'])<p class="muted reserve-name">Reserve for <bdi translate="no">{{ $slot['name'] }}</bdi></p>@endif
@endforeach
</section></div>
@include('comparison')
@if($expenses->isNotEmpty())
<section class="panel mt-4"><h2>Expense details</h2>
<div class="table-responsive" tabindex="0" role="region" aria-label="Expense details"><table class="table align-middle"><thead><tr><th>Date</th><th>Category</th><th>Description</th><th class="text-end">EGP</th></tr></thead><tbody>
@foreach($expenses as $row)<tr><td>{{ $row->entry_date }}</td><td @if($row->category->user_id) translate="no" @endif>{{ $row->category->name }}</td><td><bdi translate="no">{{ $row->note }}</bdi>@if($row->uses_reserve)<small class="d-block muted">Reserve · <bdi translate="no">{{ $summary['slots'][$row->reserve_key??'main']['name']??'' }}</bdi></small>@endif</td><td class="text-end">{{ $money($row->amount_piastres) }}</td></tr>@endforeach
</tbody></table></div></section>
@endif
<section class="mt-4" id="insights" translate="no"></section>
<script id="report-data" type="application/json">@json($analytics)</script>
<link rel="stylesheet" href="/assets/charts.css">
<script defer src="/assets/charts.js"></script>
@endsection
