@extends('layout')
@section('title','Manage savings')
@section('heading'){{ $gift?'Delete contribution':'Manage goal' }}@endsection
@section('actions')<a class="secondary" href="/goals">Back to goals</a>@endsection
@section('content')
@php($refund=$gift?$gift->amount_piastres:$current->sum('amount_piastres'))
@php($total=$goal->contributions->sum('amount_piastres'))
<div class="grid2">
<section class="panel goalpanel">
@include('progress')
@if($gift)
<div class="line"><span>{{ date('j M Y',strtotime($gift->contributed_on)) }}</span><b>{{ $money($refund) }} EGP</b></div>
<p class="muted">Only this contribution will be removed. The goal will stay active.</p>
@else
<form class="stack mt-4" method="post" action="/edit-goal">@csrf
<input type="hidden" name="month" value="{{ $month }}">
<input type="hidden" name="goal" value="{{ $goal->id }}">
<input type="hidden" name="goal_version" value="{{ $goal->version() }}">
<label>Goal name<input @include('field',['field'=>'name']) name="name" maxlength="50" required value="{{ old('name',$goal->name) }}"></label>
<label>Target (EGP)<input @include('field',['field'=>'amount','hint'=>'target-hint']) name="amount" type="number" required step=".01" min=".01" max="99999999.99" value="{{ old('amount',$decimal($goal->target_piastres)) }}"></label>
<p id="target-hint" class="hint">The target must cover the EGP {{ $money($total) }} already saved.</p>
<label>Deadline (optional)<input @include('field',['field'=>'deadline']) type="date" name="deadline" value="{{ old('deadline',$goal->deadline) }}"></label>
<div class="actions"><button class="primary">Save changes</button><a class="secondary" href="/goals">Cancel</a></div>
</form>
@endif
</section>
<section class="panel">
<h2>{{ $gift?'Review deletion':'Delete goal' }}</h2>
<p class="muted mt-3">This will return EGP {{ $money($refund) }} to this month’s budget. Earlier monthly reports will stay unchanged.</p>
@if(!$gift && $goal->contributions->count()>$current->count())
<p class="muted mt-2">Earlier savings will stay set aside. Archive a completed goal instead to keep its history available.</p>
@endif
<div class="line"><span>Available after deletion</span><b>{{ $money($summary['free']+$refund) }} EGP</b></div>
<form class="stack" method="post" action="{{ $gift?'/remove-contribution':'/delete-goal' }}">@csrf
<input type="hidden" name="month" value="{{ $month }}">
<input type="hidden" name="version" value="{{ $summary['version'] }}">
<input type="hidden" name="goal" value="{{ $goal->id }}">
<input type="hidden" name="goal_version" value="{{ $goal->version() }}">
@if($gift)<input type="hidden" name="id" value="{{ $gift->id }}">@endif
<label class="check"><input @include('field',['field'=>'confirm']) type="checkbox" name="confirm" required value="1">I understand this cannot be undone.</label>
<div class="actions"><button class="secondary text-danger">{{ $gift?'Delete contribution':'Delete goal' }}</button>
@if($gift)<a class="secondary" href="/goals">Cancel</a>@endif</div>
</form>
</section>
</div>
@endsection
