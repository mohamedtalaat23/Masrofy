@php($total=$goal->contributions->sum('amount_piastres'))
@php($pct=intdiv($total*100,$goal->target_piastres))
<div class="goal">
<div class="between goal-title"><b><i class="bi bi-{{ str_contains(strtolower($goal->name),'laptop')?'laptop':(str_contains(strtolower($goal->name),'trip')?'airplane':'bullseye') }}"></i> <span translate="no">{{ $goal->name }}</span></b><strong>{{ $pct }}%</strong></div>
<div class="track"><div style="width:{{ $pct }}%"></div></div>
<div class="between sub"><span>{{ $money($total) }} of {{ $money($goal->target_piastres) }} EGP</span><span>{{ $pct===100?'Complete':$money($goal->target_piastres-$total).' left' }}</span></div>
</div>
