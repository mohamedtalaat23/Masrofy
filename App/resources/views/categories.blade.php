@extends('layout')
@section('title','Categories')
@section('heading','Categories')
@section('actions')<a class="secondary" href="/transactions">Transactions</a>@endsection
@section('content')
<div class="grid2">
<section class="panel">
<h2>My categories</h2>
@forelse($custom as $c)
<div class="tool-row">
<p class="eyebrow">{{ ucfirst($c->kind) }} @if($c->retired) · Archived @endif</p>
@if($c->retired)
<form method="post" class="actions" action="/tools/reactivate">@csrf
<input type="hidden" name="id" value="{{ $c->id }}"><b translate="no">{{ $c->name }}</b><button class="secondary">Restore</button></form>
@else
<form method="post" class="actions" action="/tools/rename">@csrf
<input type="hidden" name="id" value="{{ $c->id }}">
<label class="flex-grow-1">Category name<input name="name" value="{{ $c->name }}" required maxlength="40"></label>
<button class="secondary align-self-end">Rename</button></form>
<form method="post" class="actions mt-2" action="/tools/retire">@csrf
<input type="hidden" name="id" value="{{ $c->id }}">
@if($linked->contains($c->id))
<label class="flex-grow-1">Replace on schedules and pending entries
<select name="replacement" required><option value="">Choose a category</option>
@foreach($categories->where('kind',$c->kind)->where('id','!=',$c->id) as $alt)
<option value="{{ $alt->id }}" @if($alt->user_id) translate="no" @endif>{{ $alt->name }}</option>
@endforeach
</select></label>
@endif
<button class="secondary align-self-end">Archive category</button></form>
@endif
</div>
@empty<p class="empty">Add a category for costs or income you track separately.</p>@endforelse
<p class="muted mt-3">Renaming updates earlier reports. Archiving keeps past transactions intact.</p>
</section>
<section class="panel">
<h2>New category</h2>
<form method="post" action="/tools/create-category" class="stack mt-3">@csrf
<label>Category name<input id="name" name="name" maxlength="40" required></label>
<label>Type<select id="kind" name="kind"><option value="expense">Expense</option><option value="income">Income</option></select></label>
<button class="primary">Add category</button>
</form>
</section></div>
@endsection
