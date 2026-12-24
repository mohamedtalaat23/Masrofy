@extends('layout')
@section('title',isset($register)?'Create account':'Sign in')
@section('guest')
<main class="welcome" id="main" tabindex="-1">
<section class="cover"><a class="brand" href="/"><img src="/assets/mark.svg" alt="">Masrofy</a>
<div><div class="overline">STUDENT BUDGET PLANNER</div>
<h1>Make your money<br>last the month.</h1>
<p>Set aside the essentials, save for something big and see what you can spend today.</p></div></section>
<section class="sign"><div><h2>{{ isset($register)?'Create your account':'Welcome back' }}</h2>
<p class="muted mb-4">{{ isset($register)?'Start a monthly plan in Egyptian pounds.':'Sign in to your Masrofy account.' }}</p>
@include('errors')
@if(session('ok'))<div class="alert alert-success" role="status">{{ session('ok') }}</div>@endif
<form method="post" class="stack">@csrf
@isset($register)<label>Full name<input @include('field',['field'=>'name']) name="name" maxlength="60" required autocomplete="name" value="{{ old('name') }}"></label>@endisset
<label>Email address<input @include('field',['field'=>'email']) type="email" name="email" required autocomplete="email" placeholder="you@example.com" value="{{ old('email') }}"></label>
<label>Password<input @include('field',['field'=>'password']) type="password" name="password" required minlength="8" maxlength="72" placeholder="At least 8 characters" autocomplete="{{ isset($register)?'new-password':'current-password' }}"></label>
@isset($register)<label>Confirm password<input @include('field',['field'=>'password_confirmation']) type="password" name="password_confirmation" required autocomplete="new-password"></label>@endisset
<button class="primary">{{ isset($register)?'Create account':'Sign in' }} <i class="bi bi-arrow-right"></i></button>
</form>
@isset($register)<p class="mt-4">Already registered? <a href="/login">Sign in</a></p>
@else
<p class="mt-3 text-center"><a href="/forgot-password">Forgot password?</a></p>
@if(config('app.demo'))
<form method="post" action="/demo" class="mt-3 d-grid">@csrf<button class="secondary"><i class="bi bi-play-circle"></i> Explore demo account</button></form>
@endif
<p class="mt-4 text-center muted">New to Masrofy? <a href="/register">Create account</a></p>
@endisset
</div></section></main>
@endsection
