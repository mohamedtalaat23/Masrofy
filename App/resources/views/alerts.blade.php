@extends('layout')
@section('title','Notifications')
@section('heading','Notifications')
@section('actions')
<form action="/tools/read" method="post">@csrf<button class="secondary">Mark all as read</button></form>
@endsection
@section('content')
<div class="grid2">
<section class="panel">
<h2>Notification history</h2>
@forelse($alerts as $alert)
<div class="tool-row"><div class="eyebrow">{{ $alert->day }} @unless($alert->seen) · Unread @endunless</div>
@include('notice',['kind'=>$alert->kind,'subject'=>$alert->subject])</div>
@empty<p class="empty">You have no notifications yet.</p>@endforelse
<div class="actions mt-3">@if($alerts->previousPageUrl())<a class="secondary" href="{{ $alerts->previousPageUrl() }}">Newer</a>@endif
@if($alerts->nextPageUrl())<a class="secondary" href="{{ $alerts->nextPageUrl() }}">Older</a>@endif</div>
</section>
<section class="panel" id="preferences">
<h2>Alert settings</h2>
<p class="muted mt-2">Choose which reminders appear in Masrofy. Shortfall reviews always stay on.</p>
<form method="post" action="/tools/preferences">@csrf
@foreach(\App\StudentDay::DEFAULTS as $key=>[$label,$default,$max,$unit])
<div class="tool-row">
<label class="check"><input type="checkbox" name="enabled[{{ $key }}]" value="1" @checked($preferences[$key]['enabled'])>{{ $label }}</label>
<label class="actions"><input id="levels.{{ $key }}" class="threshold" name="levels[{{ $key }}]" type="number" min="0" max="{{ $max }}" value="{{ $preferences[$key]['value'] }}" required>{{ $unit }}</label>
</div>
@endforeach
<button class="primary mt-2">Save alert settings</button>
</form></section>
</div>
@endsection
