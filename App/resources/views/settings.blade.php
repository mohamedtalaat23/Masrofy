@extends('layout')
@section('title','Account settings')
@section('heading','Account settings')
@section('actions')<a class="secondary" href="/alerts#preferences">Alert settings</a>@endsection
@section('content')
<div class="grid2 settings">
<section class="panel">
<h2>Profile</h2>
<form action="/settings/profile" class="stack mt-4" method="post">@csrf
<label>Full name<input @include('field',['scope'=>'profile','field'=>'name']) name="name" maxlength="60" required autocomplete="name" value="{{ old('name',auth()->user()->name) }}"></label>
@unless(session('demoDay'))
<label>Email address<input @include('field',['scope'=>'profile','field'=>'email']) name="email" type="email" maxlength="255" required autocomplete="email" value="{{ old('email',auth()->user()->email) }}"></label>
<label>Current password<input @include('field',['scope'=>'profile','field'=>'current_password','hint'=>'email-hint']) name="current_password" type="password" autocomplete="current-password"></label>
<p class="hint" id="email-hint">Required only when you change your email. Password reset links go to the saved address.</p>
@endunless
<div class="actions"><button class="primary">Save profile</button></div>
</form>
</section>
@if(session('demoDay'))
<section class="panel tint"><h2>Demo account</h2><p class="mt-2">You can try changing the display name. Create a personal account to manage your email and password.</p></section>
@else
<section class="panel">
<h2>Change password</h2>
<form action="/settings/password" class="stack mt-4" method="post">@csrf
<label>Current password<input @include('field',['scope'=>'security','field'=>'current_password']) name="current_password" type="password" required autocomplete="current-password"></label>
@include('new-password',['scope'=>'security'])
<div class="actions"><button class="primary">Update password</button></div>
</form>
</section>
@endif
</div>
@endsection
