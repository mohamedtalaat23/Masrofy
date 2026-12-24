@extends('layout')
@section('title','Overview')
@section('heading')Hello, {{ explode(' ',auth()->user()->name)[0] }}@endsection
@section('actions')
<button class="secondary" data-open="preview"><i class="bi bi-calculator"></i>Can I afford it?</button>
<a class="primary" href="/entry"><i class="bi bi-plus-lg"></i>Add transaction</a>
@endsection
@section('content')
@include('availability')
@if(count($warnings??[]))
<section class="panel mb-3 notices"><div class="between"><h2>Budget alerts</h2><a href="/alerts">View notifications</a></div>
@foreach(collect($warnings)->unique('kind') as $notice)
@include('notice',$notice)
@endforeach
</section>
@endif
<div class="grid2">
<div @class(['hero','wide-figures'=>max(strlen($money($summary['free'])),strlen($money($summary['cash'])),strlen($money($summary['reserve'])))>7])>
<div class="between"><span>Available to spend</span><span class="days">{{ $summary['days'] }} {{ Str::plural('day',$summary['days']) }} left</span></div>
<strong class="big">{{ $money($summary['free']) }} <small>EGP</small></strong>
<div class="heroBottom"><div>Monthly balance<b>{{ $money($summary['cash']) }} EGP</b></div>
<div>Reserved <i class="bi bi-lock"></i><b>{{ $money($summary['reserve']) }} EGP</b></div></div>
</div>
<section class="panel guide"><div class="between"><h2>Today's guide</h2><i class="disc bi bi-brightness-high"></i></div>
<strong class="big">{{ $money($summary['daily']) }} <small>EGP / day</small></strong>
<p class="muted">Available money spread over {{ $summary['days'] }} {{ Str::plural('day',$summary['days']) }}, including today.</p>
<a href="/plan">View monthly plan <i class="bi bi-arrow-right"></i></a>
</section></div>
<div class="stats">
@foreach(['income'=>['arrow-down-left','Income'],'expenses'=>['arrow-up-right','Expenses'],'saved'=>['piggy-bank','Saved this month']] as $key=>[$icon,$label])
<div class="panel stat"><i class="disc bi bi-{{ $icon }}"></i><div>{{ $label }}<strong>{{ $money($summary[$key]) }} <small>EGP</small></strong></div></div>
@endforeach
</div>
<div class="grid2">
<section class="panel"><div class="between"><h2>Recent transactions</h2><a href="/transactions">View all <i class="bi bi-arrow-right"></i></a></div>
@include('rows',['rows'=>$entries->take(4)])</section>
<section class="panel"><div class="between"><h2>Savings goals</h2><a href="/goals">Manage <i class="bi bi-arrow-right"></i></a></div>
@forelse($goals->take(3) as $goal)
@include('progress')
@empty<p class="empty">Choose New goal below to set a savings target.</p>@endforelse
<a class="secondary w-100 mt-4" href="/goals#create"><i class="bi bi-plus-lg"></i>New goal</a>
</section></div>
<dialog id="preview" aria-labelledby="try">
<div class="between"><h2 id="try">Can I afford it?</h2><button type="button" class="plain" data-close aria-label="Close"><i class="bi bi-x-lg"></i></button></div>
<p class="muted mt-2">This is an estimate. Recording here saves an ordinary expense without using your reserve. <a href="/entry">Use the full transaction form</a> to apply a reserve.</p>
@php($recover=session('failedForm')==='preview')
<form class="stack" action="/entry" method="post" id="calculator" data-free="{{ $summary['free'] }}" data-days="{{ $summary['days'] }}" data-cash="{{ $summary['cash'] }}">@csrf
@if($recover) @include('errors') @endif
@include('keys')
<input type="hidden" name="source" value="calculator">
<input type="hidden" name="date" value="{{ $today->toDateString() }}">
<label>Purchase amount (EGP)<input @include('field',['field'=>'amount','scope'=>'preview']) autofocus required name="amount" type="text" inputmode="decimal" placeholder="0.00" value="{{ $recover?old('amount'):'' }}"></label>
<label>Category<select @include('field',['field'=>'category','scope'=>'preview']) name="category">@foreach($categories->where('kind','expense') as $c)<option value="{{ $c->id }}" @if($c->user_id) translate="no" @endif @selected($recover && old('category')==$c->id)>{{ $c->name }}</option>@endforeach</select></label>
<label>Description (optional)<input @include('field',['field'=>'note','scope'=>'preview']) name="note" maxlength="120" value="{{ $recover?old('note'):'' }}"></label>
<div class="result" tabindex="0" role="group" aria-label="Purchase estimate" aria-live="polite"></div>
@if($recover && $errors->has('shortfall'))
<label class="check">
<input type="hidden" name="reviewed_shortfall" value="{{ session('reviewedShortfall') }}">
<input @include('field',['field'=>'shortfall','scope'=>'preview']) type="checkbox" name="ack" value="1">I understand the total shortfall and want to record this purchase.</label>
@endif
<div class="actions"><button type="button" class="secondary" data-close>Cancel</button><button class="primary">Record purchase</button></div>
</form>
</dialog>
@endsection
