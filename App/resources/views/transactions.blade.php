@extends('layout')
@section('title','Transactions')
@section('heading','Transactions')
@section('actions')<a class="primary" href="/entry"><i class="bi bi-plus-lg"></i>Add transaction</a>@endsection
@section('content')
<section class="panel">
<div class="between"><h2>{{ $today->format('F Y') }}</h2>
<select aria-label="Filter by category" id="filter"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
@include('rows',['rows'=>$entries])
<p id="none" hidden class="empty">No entries in that category.</p>
</section>
@endsection
