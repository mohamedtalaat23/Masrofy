@extends('layout')
@section('title','Transactions')
@section('heading','Transactions')
@section('actions')
<a class="secondary" href="/recurring"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>Recurring</a>
<a class="secondary" href="/categories">Categories</a><a class="primary" href="/entry"><i class="bi bi-plus-lg"></i>Add transaction</a>@endsection
@section('content')
<section class="panel" id="transactions">
<div class="transaction-tools">
<h2>{{ $today->format('F Y') }}</h2>
<div class="note-search">
<label for="note-search">Search notes</label>
<input id="note-search" type="search" placeholder="e.g. Campus lunch" autocomplete="off">
<button type="button" class="plain" id="clear-search" aria-label="Clear search" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button>
</div>
<div>
<label for="filter">Category</label>
<select aria-label="Filter by category" id="filter"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c->id }}" @if($c->user_id) translate="no" @endif>{{ $c->name }}</option>@endforeach</select>
</div>
</div>
<p class="muted" id="match-count" role="status" aria-live="polite"></p>
@include('rows',['rows'=>$entries])
<div id="none" hidden class="empty">
<p>No entries match your filters.</p>
<button type="button" class="secondary mt-2" id="clear-filter">Clear filter</button>
</div>
</section>
@endsection
