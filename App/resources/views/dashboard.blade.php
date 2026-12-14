@extends('layout')
@section('title','Overview')
@section('heading')Hello, {{ explode(' ',auth()->user()->name)[0] }}@endsection
@section('actions')
<button class="secondary" data-open="preview"><i class="bi bi-calculator"></i>Can I afford it?</button>
<a class="primary" href="/entry"><i class="bi bi-plus-lg"></i>Add transaction</a>
@endsection
@section('content')
@if($summary['free']<=0)
<p class="alert alert-warning">No free spending money left. Shortfall of EGP {{ $money(-$summary['free']) }}. <a href="/plan">Review plan</a></p>
@endif
<div class="grid2">
<div class="hero">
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
@empty<p class="empty">Start with a name and a target amount.</p>@endforelse
<a class="secondary w-100 mt-4" href="/goals#create"><i class="bi bi-plus-lg"></i>New goal</a>
</section></div>
<dialog id="preview" aria-labelledby="try">
<div class="between"><h2 id="try">Can I afford it?</h2><button type="button" class="plain" data-close aria-label="Close"><i class="bi bi-x-lg"></i></button></div>
<p class="muted mt-2">Try a purchase without changing your budget.</p>
<form class="stack" action="/entry" method="post" id="calculator" data-free="{{ $summary['free'] }}" data-days="{{ $summary['days'] }}" data-cash="{{ $summary['cash'] }}">@csrf
@include('keys')
<input type="hidden" name="date" value="{{ $today->toDateString() }}">
<label>Purchase amount (EGP)<input autofocus required name="amount" type="number" step=".01" min=".01" max="99999999.99" placeholder="0.00"></label>
<label>Category<select name="category">@foreach($categories->where('kind','expense') as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
<div class="result" aria-live="polite"></div>
<label class="check" hidden><input type="checkbox" name="ack" value="1">Record despite this warning</label>
<div class="actions"><button type="button" class="secondary" data-close>Cancel</button><button class="primary">Record purchase</button></div>
</form>
</dialog>
@endsection
