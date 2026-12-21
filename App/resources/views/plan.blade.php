@extends('layout')
@section('title','Monthly plan')
@section('heading'){{ $plan?'Monthly plan':'Set up your month' }}@endsection
@section('content')
@if($plan) @include('availability') @endif
<div class="grid2">
<section class="panel"><h2>{{ $today->format('F Y') }}</h2>
<form class="stack mt-4" method="post">@csrf
<input type="hidden" name="month" value="{{ $month }}">
<label>Starting cash (EGP)<input @include('field',['field'=>'opening','hint'=>'opening-hint']) type="number" required step=".01" name="opening" value="{{ old('opening',$plan?$decimal($plan->opening_piastres):'') }}" min="0" max="99999999.99"></label>
<p id="opening-hint" class="hint">Include unspent cash carried over. Exclude previous savings and any income recorded separately.</p>
<label>Reserve for essentials (EGP)<input @include('field',['field'=>'reserve']) type="number" name="reserve" value="{{ old('reserve',$decimal($plan?->reserve_piastres??0)) }}" required min="0" step=".01" max="99999999.99"></label>
<label>Reserve name<input @include('field',['field'=>'label']) name="label" placeholder="e.g. Campus transport" maxlength="40" value="{{ old('label',$plan?->reserve_label) }}"></label>
<button class="primary">Save monthly plan</button>
</form></section>
<section class="panel"><i class="disc bi bi-calendar3 mb-3"></i><h2>How the reserve works</h2>
<p class="muted mt-3">Set aside money for one essential cost. Mark a matching expense as paid from the reserve. Your balance and the reserve fall together, so you never deduct it twice.</p>
@if($plan)
<div class="line"><span>{{ $plan->reserve_label ?: 'Reserve' }} remaining</span><b>{{ $money($summary['reserve']) }} EGP</b></div>
<div class="line"><span>Saved this month</span><b>{{ $money($summary['saved']) }} EGP</b></div>
<div class="line"><span>Available to spend</span><b>{{ $money($summary['free']) }} EGP</b></div>
@endif
</section></div>
@endsection
