@extends('layout')
@section('title','Transaction')
@section('heading'){{ $entry?'Edit transaction':'Add transaction' }}@endsection
@section('content')
<div class="grid2">
<section class="panel">
<form method="post" class="stack">@csrf
@include('keys')
@if($entry)<input type="hidden" name="id" value="{{ $entry->id }}">@endif
<label>Amount (EGP)<input required name="amount" type="number" min=".01" max="99999999.99" step=".01" placeholder="0.00" value="{{ old('amount',$entry?$decimal($entry->amount_piastres):'') }}"></label>
<label>Category<select name="category" id="kind">
@foreach(['expense','income'] as $kind)
<optgroup label="{{ ucfirst($kind) }}">@foreach($categories->where('kind',$kind) as $c)
<option data-kind="{{ $kind }}" value="{{ $c->id }}" @selected(old('category',$entry?->category_id)==$c->id)>{{ ucfirst($kind) }} · {{ $c->name }}</option>
@endforeach</optgroup>
@endforeach</select></label>
<label>Date<input type="date" name="date" required min="{{ $month }}" max="{{ $today->toDateString() }}" value="{{ old('date',$entry?->entry_date??$today->toDateString()) }}"></label>
<label>Description (optional)<input name="note" placeholder="e.g. Lunch on campus" value="{{ old('note',$entry?->note) }}" maxlength="120"></label>
@if($plan->reserve_piastres)
<label class="check" id="reserve"><input name="reserve" type="checkbox" value="1" @checked(old('reserve',$entry?->uses_reserve))>Use reserve for {{ $plan->reserve_label }}</label>
@endif
@if($errors->has('budget'))<label class="check"><input name="ack" value="1" type="checkbox">I understand the shortfall and want to save this entry.</label>@endif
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
