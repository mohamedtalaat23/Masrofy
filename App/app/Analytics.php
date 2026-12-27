<?php
namespace App;
use Carbon\CarbonImmutable as Date;
use Illuminate\Support\Facades\DB;

class Analytics {
    public static function report($user,$plan,$today,array $summary): array {
        $end=Date::parse($plan->month_start);
        $start=$end->subMonths(11);
        $plans=$user->plans()->where('month_start','>=',$start->toDateString())->where('month_start','<',$plan->month_start)
            ->with('entries.category','contributions')->get()->keyBy('month_start');
        $plans->put($plan->month_start,$plan);
        $history=[]; $labels=[];
        for($i=0;$i<12;$i++){
            $date=$start->addMonths($i);
            $p=$plans->get($date->toDateString());
            $month=$date->format('Y-m');
            if(!$p){ $history[$month]=null;continue; }
            $totals=$p===$plan ? $summary : BudgetCalculator::summary($p,1);
            $groups=[];
            foreach($p->entries as $row){
                if($row->category->kind!=='expense') continue;
                $id=$row->category_id;
                $labels[$id]=[$row->category->name,(bool)$row->category->user_id];
                $groups[$id]=($groups[$id]??0)+$row->amount_piastres;
            }
            $history[$month]=[$totals['income'],$totals['expenses'],$totals['saved'],$groups];
        }
        $snapshots=DB::table('guides')->where('monthly_plan_id',$plan->id)->pluck('amount','day');
        $spent=$summary['spending'];
        $limit=$today->format('Y-m')===$end->format('Y-m')?$today->day:$end->daysInMonth;
        $slots=$summary['slots'];
        $free=$plan->opening_piastres-array_sum(array_column($slots,'amount'));
        $income=$plan->entries->where('category.kind','income')->groupBy('entry_date');
        $savings=$plan->contributions->groupBy('contributed_on');
        $daily=[];
        for($i=1;$i<=$limit;$i++){
            $day=$end->day($i)->toDateString();
            $daily[]=[$day,$spent[$day]??0,$snapshots[$day]??intdiv(max(0,$free),$end->daysInMonth-$i+1),!isset($snapshots[$day])];
            $free+=($income->get($day)?->sum('amount_piastres')??0)-($spent[$day]??0)-($savings->get($day)?->sum('amount_piastres')??0);
        }
        $bars=[];
        foreach($slots as $slot) if($slot['amount']) $bars[]=['Reserve',$slot['name'],min($slot['amount'],$slot['used']),$slot['amount']];
        foreach($user->goals()->whereNull('archived_at')->with('contributions')->get() as $goal)
            $bars[]=['Goal',$goal->name,$goal->contributions->sum('amount_piastres'),$goal->target_piastres];
        $current=$today->format('Y-m');
        return compact('history','labels','bars','daily','current');
    }
}
