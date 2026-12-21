@extends('layout')
@section('title','Transaction')
@section('heading'){{ $entry?'Edit transaction':'Add transaction' }}@endsection
@section('content')
<div class="grid2">
<section class="panel">
<form method="post" class="stack" id="entry">@csrf
@include('keys')
@if($entry)<input type="hidden" name="id" value="{{ $entry->id }}">@endif
<label>Amount (EGP)<input @include('field',['field'=>'amount']) required name="amount" type="number" min=".01" max="99999999.99" step=".01" placeholder="0.00" value="{{ old('amount',$entry?$decimal($entry->amount_piastres):'') }}"></label>
<label>Category<select name="category" @include('field',['field'=>'category'])>
@foreach(['expense','income'] as $kind)
<optgroup label="{{ ucfirst($kind) }}">@foreach($categories->where('kind',$kind) as $c)
<option data-kind="{{ $kind }}" value="{{ $c->id }}" @selected(old('category',$entry?->category_id)==$c->id)>{{ ucfirst($kind) }} · {{ $c->name }}</option>
@endforeach</optgroup>
@endforeach</select></label>
<label>Date<input @include('field',['field'=>'date']) type="date" name="date" required min="{{ $month }}" max="{{ $today->toDateString() }}" value="{{ old('date',$entry?->entry_date??$today->toDateString()) }}"></label>
<label>Description (optional)<input @include('field',['field'=>'note']) name="note" placeholder="e.g. Lunch on campus" value="{{ old('note',$entry?->note) }}" maxlength="120"></label>
@if($plan->reserve_piastres)
@php($headroom=max(0,$plan->reserve_piastres-$summary['used']+($entry?->uses_reserve?$entry->amount_piastres:0)))
<input type="hidden" name="reserve" value="0">
<div id="reserve">
<label class="check"><input id="use-reserve" aria-describedby="reserve-hint" name="reserve" type="checkbox" value="1" @checked(old('reserve',$entry?->uses_reserve))><span>Use {{ $plan->reserve_label }} reserve</span></label>
<p class="hint mt-1" id="reserve-hint">
@if($entry?->uses_reserve) Excluding this expense, @endif
@if($headroom)
EGP {{ $money($headroom) }} remains. Any amount above this will reduce your available spending money.
@else
EGP 0 left. The reserve is used up. Checking this box still tags the expense, but the full amount reduces your available spending money.
@endif
</p></div>
@endif
@if($errors->has('shortfall'))
<label class="check">
<input type="hidden" name="reviewed_shortfall" value="{{ session('reviewedShortfall') }}">
<input @include('field',['field'=>'shortfall']) name="ack" value="1" type="checkbox">I understand the total shortfall and want to save this entry.</label>
@endif
<div class="actions"><button class="primary">{{ $entry?'Save changes':'Save transaction' }}</button><a href="/transactions" class="secondary">Cancel</a></div>
</form>
@if($entry)
<form method="post" action="/delete" class="remove">@csrf
<input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="id" value="{{ $entry->id }}">
<button class="plain text-danger mt-3"><i class="bi bi-trash"></i> Delete transaction</button></form>
@endif
</section>
<section class="panel"><h2>Before this change</h2>
<div class="line">Available to spend<b>{{ $money($summary['free']) }} EGP</b></div>
<div class="line">Remaining reserve<b>{{ $money($summary['reserve']) }} EGP</b></div>
<p class="muted mt-3">Amounts are positive. The category determines whether you received or spent the money.</p>
</section></div>
@endsection
