@extends('layout')
@section('title',$archive?'Archived goals':'Savings goals')
@section('heading',$archive?'Archived goals':'Savings goals')
@section('actions')
@if($archive)
<a class="secondary" href="/goals"><i class="bi bi-arrow-left"></i>Back to goals</a>
@else
<a class="secondary" href="/goals?archive=1"><i aria-hidden="true" class="bi bi-archive"></i>Archive</a>
<a href="#create" class="primary"><i class="bi bi-plus-lg"></i>New goal</a>
@endif
@endsection
@section('content')
@unless($archive) @include('availability') @endunless
<div class="grid2">
<div class="stack">
@forelse($goals as $goal)
@php($goalForm='goal-'.$goal->id)
<section class="panel goalpanel">
@include('progress')
@include('deadline')
@if($archive || $goal->isComplete())
<form action="{{ $archive?'/restore':'/archive' }}" method="post" class="mt-3">@csrf
<input type="hidden" name="month" value="{{ $month }}">
<input type="hidden" name="goal" value="{{ $goal->id }}">
<button class="secondary"><i aria-hidden="true" class="bi bi-{{ $archive?'arrow-counterclockwise':'archive' }}"></i>{{ $archive?'Restore goal':'Archive goal' }}</button>
</form>
@else
<form action="/save" method="post" class="inline contribution" data-free="{{ $summary['free'] }}" data-days="{{ $summary['days'] }}" data-limit="{{ $goal->target_piastres-$goal->contributions->sum('amount_piastres') }}">@csrf
@include('keys')
<input type="hidden" name="goal" value="{{ $goal->id }}">
<label>Contribution (EGP)<input @include('field',['scope'=>$goalForm,'field'=>'amount']) name="amount" type="number" min=".01" step=".01" max="99999999.99" placeholder="0.00" required value="{{ session('failedForm')===$goalForm?old('amount'):'' }}"></label>
<button class="primary">Save money</button></form><output class="contribution-preview muted mt-2" aria-live="polite"></output>
@endif
<details class="mt-3" @if(str_starts_with(session('failedForm',''),$goalForm.'-gift-')) open @endif><summary>Contribution history ({{ $goal->contributions->count() }})</summary>
@forelse($goal->contributions as $gift)
<div class="line"><span>{{ date('j M Y',strtotime($gift->contributed_on)) }}</span><b>{{ $money($gift->amount_piastres) }} EGP</b></div>
@if(!$archive && $gift->monthly_plan_id===$plan->id)
@php($giftForm=$goalForm.'-gift-'.$gift->id)
<form action="/save" method="post" class="inline mt-0">@csrf
@include('keys')
<input type="hidden" name="goal" value="{{ $goal->id }}"><input type="hidden" name="id" value="{{ $gift->id }}">
<input type="hidden" name="correction_version" value="{{ \App\BudgetCalculator::correctionVersion($gift,$summary['version']) }}">
<input @include('field',['scope'=>$giftForm,'field'=>'amount']) aria-label="Correct contribution" type="number" required name="amount" min=".01" step=".01" value="{{ session('failedForm')===$giftForm && !$errors->has('stale') ? old('amount') : $decimal($gift->amount_piastres) }}"><button class="secondary">Correct</button></form>
<a class="danger-link" href="/manage-goal?goal={{ $goal->id }}&amp;gift={{ $gift->id }}">Delete contribution</a>
@endif
@empty<p>No contributions yet.</p>@endforelse</details>
@unless($archive)
<a class="manage-link" href="/manage-goal?goal={{ $goal->id }}"><i aria-hidden="true" class="bi bi-pencil"></i>Edit or delete goal</a>
@endunless
</section>
@empty
<section class="panel">
@if($archive)
<h2>No archived goals yet</h2><p class="muted mt-3">Once a goal reaches 100%, choose Archive goal to move it here.</p>
@else
<h2>What are you saving for?</h2><p class="muted mt-3">Create a goal, then set aside money from your monthly budget.</p>
@endif
</section>
@endforelse
</div>
<div class="stack">
@if($archive)
<section class="panel tint"><h2>Completed goals</h2>
<p class="mt-2">Archived goals stay in your savings history and monthly reports. Restore a goal to see it on your dashboard again or correct a current contribution.</p></section>
@else
<div class="panel tint"><h2>Available to save</h2><strong class="big">{{ $money(max(0,$summary['free'])) }} <small>EGP</small></strong>
<p>Every contribution reduces this month's available money. Your daily guide is {{ $money($summary['daily']) }} EGP.</p></div>
<section class="panel" id="create"><h2>New goal</h2>
<form method="post" action="/goal" class="stack mt-4">@csrf
<input type="hidden" name="month" value="{{ $month }}">
<label>Goal name<input @include('field',['scope'=>'create','field'=>'name']) maxlength="50" name="name" required placeholder="e.g. New headphones" value="{{ session('failedForm')==='create'?old('name'):'' }}"></label>
<label>Target (EGP)<input @include('field',['scope'=>'create','field'=>'amount']) type="number" required name="amount" min=".01" step=".01" max="99999999.99" placeholder="0.00" value="{{ session('failedForm')==='create'?old('amount'):'' }}"></label>
<label>Deadline (optional)<input @include('field',['field'=>'deadline','scope'=>'create']) type="date" name="deadline" value="{{ session('failedForm')==='create'?old('deadline'):'' }}"></label>
<button class="primary">Create goal</button></form></section>
@endif
</div></div>
@endsection
