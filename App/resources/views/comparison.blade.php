<section class="panel comparison mt-4" aria-labelledby="comparison-title">
<h2 id="comparison-title">Month-over-month comparison</h2>
<p id="comparison-period" class="muted mt-2">
{{ date('F Y',strtotime($month)) }}@if($month===$today->format('Y-m-01')) (Month to date)@endif
@if($comparison) vs. {{ $previousMonth->format('F Y') }}@endif
</p>
@if(!$comparison)
<p class="mt-3">No previous month available.</p>
@else
<div role="table" aria-labelledby="comparison-title" aria-describedby="comparison-period">
<div role="row" class="comparison-row comparison-head">
@foreach(['Metric','Selected month','Previous month','Change','% change'] as $column)
<span role="columnheader">{{ $column }}</span>
@endforeach
</div>
@foreach($comparison as $key=>$metric)
@php
    $delta=$metric['difference'];
    $percent=$metric['percent'];
    $direction=$delta>0?'Up':($delta<0?'Down':'No change');
    $favorable=$key==='expenses' ? $delta<0 : $delta>0;
@endphp
<div role="row" class="comparison-row" data-metric="{{ $key }}">
<b role="rowheader">{{ $metric['label'] }}</b>
<div role="cell"><span class="mobile-label" aria-hidden="true">Selected month</span><span>{{ $money($metric['selected']) }} EGP</span></div>
<div role="cell"><span class="mobile-label" aria-hidden="true">Previous month</span><span>{{ $money($metric['previous']) }} EGP</span></div>
<div role="cell"><span class="mobile-label" aria-hidden="true">Change</span>
<span @class(['trend','favorable'=>$favorable])>{{ $delta>0?'+':'' }}{{ $money($delta) }} EGP <small>{{ $direction }}</small></span>
</div>
<div role="cell"><span class="mobile-label" aria-hidden="true">% change</span>
@if($percent===null)
<span aria-hidden="true">—</span><span class="visually-hidden">Percentage change not applicable</span>
@elseif(is_string($percent))
<span>{{ $percent }}</span>
@else
<span>{{ $percent>0?'+':'' }}{{ $percent }}%</span>
@endif
</div>
</div>
@endforeach
</div>
@endif
</section>
