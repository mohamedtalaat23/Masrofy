<?php
namespace App;
use Carbon\CarbonImmutable as Date;
use Illuminate\Support\Facades\DB;

class Analytics {
    private static function history($user,$plan,Date $end,array $summary): array {
        $start=$end->subMonths(11);
        // Sum contributions separately so joining multiple categories cannot multiply savings.
        $plans=$user->plans()->select('id','month_start')
            ->where('month_start','>=',$start->toDateString())->where('month_start','<',$plan->month_start)
            ->withSum('contributions as saved','amount_piastres')->get()->keyBy('month_start');
        $byPlan=collect();
        if($plans->isNotEmpty()){
            $columns=['transactions.monthly_plan_id','transactions.category_id','categories.kind','categories.name','categories.user_id'];
            $byPlan=DB::table('transactions')->join('categories','categories.id','=','transactions.category_id')
                ->whereIn('transactions.monthly_plan_id',$plans->modelKeys())
                ->select($columns)->selectRaw('SUM(transactions.amount_piastres) as amount')
                ->groupBy(...$columns)->get()->groupBy('monthly_plan_id');
        }
        $history=[]; $labels=[];
        for($i=0;$i<11;$i++){
            $date=$start->addMonths($i);
            $prior=$plans->get($date->toDateString());
            $month=$date->format('Y-m');
            if(!$prior){ $history[$month]=null;continue; }
            $income=0; $groups=[];
            foreach($byPlan->get($prior->id,[]) as $row){
                if($row->kind==='income'){
                    $income+=(int)$row->amount;
                    continue;
                }
                $labels[$row->category_id]=[$row->name,(bool)$row->user_id];
                $groups[$row->category_id]=(int)$row->amount;
            }
            $history[$month]=[$income,array_sum($groups),(int)$prior->saved,$groups];
        }

        // Keep the selected month on the same snapshot as its expense details and daily guides.
        $groups=[];
        foreach($plan->entries as $row){
            if($row->category->kind!=='expense') continue;
            $id=$row->category_id;
            $labels[$id]=[$row->category->name,(bool)$row->category->user_id];
            $groups[$id]=($groups[$id]??0)+$row->amount_piastres;
        }
        $history[$end->format('Y-m')]=[$summary['income'],$summary['expenses'],$summary['saved'],$groups];
        return [$history,$labels];
    }

    public static function report($user,$plan,$today,array $summary): array {
        $end=Date::parse($plan->month_start);
        [$history,$labels]=self::history($user,$plan,$end,$summary);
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
        $goals=$user->goals()->whereNull('archived_at')->withSum('contributions as saved','amount_piastres')->get();
        foreach($goals as $goal)
            $bars[]=['Goal',$goal->name,(int)$goal->saved,$goal->target_piastres];
        $current=$today->format('Y-m');
        return compact('history','labels','bars','daily','current');
    }
}
