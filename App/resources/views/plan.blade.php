@extends('layout')
@section('title','Monthly plan')
@section('heading'){{ $plan?'Monthly plan':'Set up your month' }}@endsection
@section('content')
@if($plan) @include('availability') @endif
@php
    // A validation redirect may flash arrays where the form expects text.
    $oldText=function($field,$default=''){
        $value=old($field,$default);
        return is_string($value) || $value===null ? ($value??'') : $default;
    };
@endphp
<div class="grid2">
<section class="panel"><h2>{{ $today->format('F Y') }}</h2>
<form class="stack mt-4" id="monthly-plan" method="post">@csrf
<input type="hidden" name="month" value="{{ $month }}">
<input type="hidden" name="version" value="{{ $summary['version']??'new' }}">
@if($carry)
<div class="result">
<b>{{ $carry['month'] }} closed with {{ $money($carry['cash']) }} EGP</b>
@if($carry['eligible'])
<p class="mt-2">This includes unspent reserve money and excludes savings. Review the suggested reserves before saving.</p>
<input type="hidden" name="prior_version" value="{{ $carry['version'] }}">
<label class="mt-3">Starting cash source<select @include('field',['field'=>'rollover']) required name="rollover">
<option value="">Choose how to start</option>
<option value="carry" @selected(old('rollover')==='carry')>Carry over {{ $money($carry['cash']) }} EGP</option>
<option value="manual" @selected(old('rollover')==='manual')>Enter a different amount</option>
</select></label>
@else
<p class="mt-2">This balance is outside the starting cash range. Check your current cash and enter it below.</p>
@endif
</div>
@endif
<label id="opening-label">Starting cash (EGP)<input @include('field',['field'=>'opening','hint'=>'opening-hint']) type="number" @if(!($carry['eligible']??false)) required @endif step=".01" name="opening" value="{{ $oldText('opening',$plan?$decimal($plan->opening_piastres):'') }}" min="0" max="99999999.99"></label>
<p id="opening-hint" class="hint">Include unspent cash carried over. Exclude previous savings and any income recorded separately.</p>
<label>Reserve for essentials (EGP)<input @include('field',['field'=>'reserve']) type="number" name="reserve" value="{{ $oldText('reserve',$decimal($plan?->reserve_piastres??$carry['slots']['main']['amount']??0)) }}" required min="0" step=".01" max="99999999.99"></label>
<label>Reserve name<input @include('field',['field'=>'label']) name="label" placeholder="e.g. Campus transport" maxlength="40" value="{{ $oldText('label',$plan?->reserve_label??$carry['slots']['main']['name']??'') }}"></label>
@php
    $previous=collect($plan?->extra_reserves??$carry['slots']??[])->except('main')
        ->map(fn($s)=>['name'=>$s['name'],'amount'=>$decimal($s['amount'])])->all();
    $submitted=old('slots',[]);
    $extras=$previous;
    if(old('slots_present')==='1' && is_array($submitted) && count($submitted)<=40){
        $extras=[];
        foreach($submitted as $key=>$slot){
            if(!preg_match('/^r[a-z0-9-]{1,38}$/D',$key)){
                $extras=$previous;
                break;
            }
            foreach(['name','amount'] as $field){
                $value=is_array($slot)?($slot[$field]??null):null;
                $extras[$key][$field]=is_string($value)?$value:($previous[$key][$field]??'');
            }
        }
    }
@endphp
<input type="hidden" name="slots_present" value="1">
<div id="extra-slots">
@foreach($extras as $key=>$slot)
@include('reserve-slot')
@endforeach
</div>
@if($errors->has('shortfall'))
<input type="hidden" name="review" value="{{ session('changeReview') }}">
<label class="check"><input @include('field',['field'=>'shortfall']) type="checkbox" name="ack" value="1">I understand the shortfall and want to save this plan.</label>
@endif
<button class="primary">Save monthly plan</button>
</form>
<button type="button" id="add-slot" class="secondary mt-3">Add another reserve</button>
<template id="slot-template">@include('reserve-slot',['key'=>'ROWKEY','slot'=>[]])</template>
</section>
<section class="panel"><i class="disc bi bi-calendar3 mb-3"></i><h2>How the reserve works</h2>
<p class="muted mt-3">Choose one reserve for each expense. Only the amount above its remaining balance comes from available money. Set the first reserve to zero to leave it unused.</p>
@if($plan)
@foreach($summary['slots'] as $slot)
@if($slot['amount'])<div class="line"><span><bdi translate="no">{{ $slot['name'] }}</bdi> remaining</span><b>{{ $money($slot['left']) }} EGP</b></div>@endif
@endforeach
<div class="line"><span>Saved this month</span><b>{{ $money($summary['saved']) }} EGP</b></div>
<div class="line"><span>Available to spend</span><b>{{ $money($summary['free']) }} EGP</b></div>
@endif
</section></div>
@endsection
