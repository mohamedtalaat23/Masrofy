<!doctype html>
<html lang="en" @if(($page??null)==='reports') class="report-page" @endif>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title','My budget') · Masrofy</title>
<script>
// Apply the saved preference before painting the page.
try {
    if (localStorage.getItem('masrofy.theme') === 'dark') document.documentElement.dataset.bsTheme='dark';
} catch {}
</script>
<link href="/assets/bootstrap.min.css" rel="stylesheet">
<link href="/assets/icons.css" rel="stylesheet">
<link href="/assets/site.css?v=10" rel="stylesheet">
<link href="/assets/mark.svg" rel="icon">
<link rel="stylesheet" href="/assets/language.css">
<script src="/assets/language.js"></script>
<script src="/assets/site.js?v=10" defer></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
@auth
<header><div class="wrap top">
<a class="brand" href="/"><img src="/assets/mark.svg" alt="">Masrofy</a>
<nav aria-label="Main">
@foreach(['dashboard'=>['grid','Overview'],'transactions'=>['arrow-left-right','Transactions'],'plan'=>['calendar3','Plan'],'goals'=>['bullseye','Goals'],'reports'=>['bar-chart','Reports']] as $key=>[$icon,$title])
<a href="/{{ $key==='dashboard'?'':$key }}" @if($key===$page || ($page==='entry'&&$key==='transactions')) aria-current="page" @endif><i class="bi bi-{{ $icon }}"></i>{{ $title }}</a>
@endforeach
</nav>
<div class="account">
@include('theme')
<a class="bell theme-toggle-link" href="/alerts" title="Notifications" aria-label="Notifications"><i class="bi bi-bell" aria-hidden="true"></i>@if($unread??0)<span>{{ $unread>99?'99+':$unread }}</span>@endif</a>
<form action="/logout" method="post" class="account">@csrf
<a class="avatar" href="/settings" aria-label="Account settings" title="Account settings" @if($page==='settings') aria-current="page" @endif>{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</a>
<button class="plain" title="Sign out" aria-label="Sign out"><i class="bi bi-box-arrow-right"></i></button></form>
</div>
</div></header>
<main class="wrap" id="main" tabindex="-1">
<div class="heading"><div><p class="eyebrow">@if(session('demoDay'))<span class="demo">Demo</span>@endif {{ $today->format('l, j F Y') }}</p>
<h1>@yield('heading')</h1></div>
<div class="actions">@yield('actions')</div></div>
@if(session('ok'))<div class="alert alert-success" role="status">{{ session('ok') }}</div>@endif
@unless($page==='dashboard' && session('failedForm')==='preview')
@include('errors')
@endunless
@yield('content')
</main>
@else
<div class="guest-theme">@include('theme')</div>
@yield('guest')
@endauth
</body></html>
