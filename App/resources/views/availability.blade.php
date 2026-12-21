@if($summary['free']===0)
<p class="alert alert-info">All available money has been allocated.</p>
@elseif($summary['free']<0)
<p class="alert alert-warning">
@if($page==='goals')
You have a shortfall of EGP {{ $money(-$summary['free']) }}. Additional savings are currently unavailable.
@else
You're short by EGP {{ $money(-$summary['free']) }}.
@if($page==='dashboard')<a href="/plan">Review your monthly plan.</a>@endif
@endif
</p>
@endif
