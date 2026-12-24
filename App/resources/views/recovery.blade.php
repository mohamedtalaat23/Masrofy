@extends('layout')
@section('title','Password recovery')
@section('guest')
<main id="main" tabindex="-1" class="recovery wrap">
<a class="brand" href="/login"><img src="/assets/mark.svg" alt="">Masrofy</a>
<section class="panel stack">
<h1>{{ isset($token)?'Choose a new password':'Forgot password?' }}</h1>
@isset($token)
<p class="muted">Confirm your email and choose a password for your account.</p>
@else
<p class="muted">Enter your account email to request a one-time link. It expires in {{ config('auth.passwords.users.expire') }} minutes.</p>
@endisset
@include('errors')
@if(session('ok'))<div class="alert alert-success" role="status">{{ session('ok') }}</div>@endif
<form method="post" action="{{ isset($token)?'/reset-password':'/forgot-password' }}" class="stack">@csrf
<label>Email address<input @include('field',['field'=>'email']) type="email" maxlength="255" required name="email" autocomplete="email" value="{{ old('email',$email??'') }}"></label>
@isset($token)
<input type="hidden" name="token" value="{{ $token }}">
@include('new-password')
@endisset
<button class="primary">{{ isset($token)?'Reset password':'Send reset link' }}</button>
</form>
<a href="/login">Back to sign in</a>
</section>
</main>
@endsection
