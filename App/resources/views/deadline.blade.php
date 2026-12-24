@if($goal->deadline && !$goal->isComplete())
@php
    $remaining=$goal->target_piastres-$goal->contributions->sum('amount_piastres');
    $days=(int)$today->copy()->startOfDay()->diffInDays(\Carbon\CarbonImmutable::parse($goal->deadline),false)+1;
@endphp
<div class="goal-pace result mt-3">
<b>{{ $days<1?'Overdue':($days===1?'Due today':'Save by') }} · {{ $goal->deadline }}</b>
@if($days>0)
<p>{{ $money((int)ceil($remaining/$days)) }} EGP / day · {{ $money((int)ceil($remaining*min(7,$days)/$days)) }} EGP {{ $days<7?'remaining':'/ week' }}</p>
@else
<p>Update the deadline or keep saving at your own pace.</p>
@endif
</div>
@endif
