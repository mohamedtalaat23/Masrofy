@extends('layout')
@section('title','Recurring transactions')
@section('heading','Recurring transactions')
@section('actions')<a class="secondary" href="/transactions">Transactions</a>@endsection
@section('content')
<div class="grid2">
<div class="stack">
<section class="panel">
<h2>Awaiting confirmation</h2>
<p class="muted mt-2">Review each entry before it changes your balance. Skip any amount already included in starting cash.</p>
@forelse($pending as $due)
<div class="tool-row">
<p class="eyebrow">{{ $due->due<$today->toDateString()?'Overdue':'Due today' }} · {{ $due->due }}</p>
<div class="between flex-wrap"><b @if($due->owner || $due->note!==null) translate="no" @endif>{{ $due->note??$due->name }}</b><b>{{ $due->kind==='income'?'+':'−' }}{{ \App\BudgetCalculator::egp($due->amount) }} EGP</b></div>
<div class="actions mt-2"><a href="/entry?occurrence={{ $due->id }}" class="primary">Review entry</a>
<form method="post" action="/tools/skip">@csrf<input type="hidden" name="id" value="{{ $due->id }}"><button class="secondary">Skip</button></form></div></div>
@empty<p class="empty">Nothing due right now.</p>@endforelse
</section>
<section class="panel"><h2>Active schedules</h2>
@forelse($schedules as $schedule)
@php($category=$categories->firstWhere('id',$schedule->category_id))
<div class="tool-row"><div class="between flex-wrap"><b @if($category->user_id || $schedule->note!==null) translate="no" @endif>{{ $schedule->note??$category->name }}</b><b>{{ \App\BudgetCalculator::egp($schedule->amount) }} EGP</b></div>
<p class="muted">{{ ucfirst($schedule->frequency) }} · Next on {{ $schedule->next_due }}</p>
<form method="post" action="/tools/stop">@csrf<input type="hidden" name="id" value="{{ $schedule->id }}"><button class="plain text-danger">Stop schedule</button></form></div>
@empty<p class="empty">No active schedules.</p>@endforelse
</section></div>
<section class="panel"><h2>New schedule</h2>
<form method="post" action="/tools/schedule" class="stack mt-3">@csrf
<input type="hidden" name="key" value="{{ is_string(old('key')) && Str::isUuid(old('key')) ? old('key') : Str::uuid() }}">
<label>Amount (EGP)<input id="amount" name="amount" type="number" min=".01" max="99999999.99" step=".01" required value="{{ old('amount') }}"></label>
<label>Category<select id="category" name="category">
@foreach($categories as $c)<option value="{{ $c->id }}" @selected(old('category')==$c->id) @if($c->user_id) data-custom @endif>{{ ucfirst($c->kind) }} · {{ $c->name }}</option>@endforeach
</select></label>
<label>Repeat<select name="frequency" id="frequency">
@foreach(['daily','weekly','monthly','yearly'] as $freq)<option value="{{ $freq }}" @selected(old('frequency','monthly')===$freq)>{{ ucfirst($freq) }}</option>@endforeach
</select></label>
<label>First date<input id="starts" name="starts" type="date" min="{{ $today->toDateString() }}" value="{{ old('starts',$today->toDateString()) }}" required></label>
<label>Description (optional)<input id="note" name="note" maxlength="120" value="{{ old('note') }}"></label>
<button class="primary">Add schedule</button>
</form></section></div>
@endsection
