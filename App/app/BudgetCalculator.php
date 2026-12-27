<?php
namespace App;
use App\Models\{GoalContribution,MonthlyPlan};

class BudgetCalculator {
    // Parse the validated decimal string without a floating-point conversion.
    public static function piastres(string $input): int {
        [$pounds,$fraction]=array_pad(explode('.',$input),2,'');
        return 100*(int)$pounds+(int)str_pad($fraction,2,'0');
    }
    // Numeric inputs and exports need two decimals and no thousands separators.
    public static function decimal(int $piastres): string {
        return sprintf('%s%d.%02d',$piastres<0?'-':'',abs(intdiv($piastres,100)),abs($piastres%100));
    }
    public static function egp(int $value): string {
        return ($value<0?'-':'').number_format(intdiv(abs($value),100)).
            ($value%100 ? '.'.str_pad(abs($value)%100,2,'0',STR_PAD_LEFT) : '');
    }
    private static function slots(MonthlyPlan $plan,array $usage): array {
        $slots=['main'=>['name'=>$plan->reserve_label,'amount'=>(int)$plan->reserve_piastres]]+($plan->extra_reserves??[]);
        foreach($slots as $key=>&$slot){
            $slot['used']=$usage[$key]??0;
            $slot['left']=max(0,$slot['amount']-$slot['used']);
        }
        return $slots;
    }
    public static function reserves(MonthlyPlan $plan,iterable $rows): array {
        $usage=[];
        foreach($rows as $row){
            if(!data_get($row,'uses_reserve')) continue;
            $key=data_get($row,'reserve_key')??'main';
            $usage[$key]=($usage[$key]??0)+(int)data_get($row,'amount_piastres');
        }
        return self::slots($plan,$usage);
    }
    public static function summary(MonthlyPlan $plan, int $days): array {
        return self::summarize($plan,$days,$plan->entries,$plan->contributions->sum('amount_piastres'));
    }

    // Background checks need daily amounts, without hydrating the entire ledger.
    public static function groupedSummary(MonthlyPlan $plan,int $days): array {
        $columns=['transactions.entry_date','categories.kind','transactions.uses_reserve','transactions.reserve_key'];
        $rows=$plan->entries()->join('categories','categories.id','=','transactions.category_id')
            ->select($columns)->selectRaw('SUM(transactions.amount_piastres) as amount_piastres')
            ->groupBy(...$columns)->toBase()->get();
        return self::summarize($plan,$days,$rows,$plan->contributions()->sum('amount_piastres'));
    }

    // Full and grouped reads share all money, reserve and daily guide calculations.
    private static function summarize(MonthlyPlan $plan,int $days,iterable $rows,int $saved): array {
        $income=$expenses=0;
        $usage=$dailyUsage=$dailyExpenses=[];
        foreach($rows as $row){
            $value=(int)data_get($row,'amount_piastres');
            $kind=$row instanceof \stdClass ? $row->kind : data_get($row,'category.kind');
            if($kind==='income'){
                $income+=$value;
                continue;
            }
            $expenses+=$value;
            $day=data_get($row,'entry_date');
            $dailyExpenses[$day]=($dailyExpenses[$day]??0)+$value;
            if(data_get($row,'uses_reserve')){
                $key=data_get($row,'reserve_key')??'main';
                $usage[$key]=($usage[$key]??0)+$value;
                $dailyUsage[$day][$key]=($dailyUsage[$day][$key]??0)+$value;
            }
        }
        $used=array_sum($usage);
        $cash=$plan->opening_piastres+$income-$expenses-$saved;
        $slots=self::slots($plan,$usage);
        $reserve=array_sum(array_column($slots,'left'));
        $free=$cash-$reserve;
        $daily=intdiv(max(0,$free),$days);
        $version=self::version($plan,$cash,$reserve,$days,$slots);
        // Entries within a day share the same total coverage. Sort at most 31 dates.
        $spending=$dailyExpenses;
        $remaining=array_map(fn($slot)=>$slot['amount'],$slots);
        ksort($dailyUsage);
        foreach($dailyUsage as $day=>$bySlot){
            foreach($bySlot as $key=>$value){
                $covered=min($remaining[$key]??0,$value);
                $spending[$day]-=$covered;
                $remaining[$key]=($remaining[$key]??0)-$covered;
            }
        }
        return compact('slots','income','expenses','used','saved','cash','reserve','free','daily','version','days',
            'dailyExpenses','spending');
    }

    public static function version(MonthlyPlan $plan,int $cash,int $reserve,int $days,?array $slots=null): string {
        $slots??=self::reserves($plan,$plan->entries);
        // Even an exhausted reserve can change the outcome of editing a tagged expense.
        return hash('sha256',implode(':',[$plan->id,$cash,$reserve,$plan->reserve_piastres,$days,
            $plan->opening_piastres,$plan->reserve_label,json_encode($slots)]));
    }

    public static function correctionVersion(GoalContribution $gift,string $planVersion): string {
        return hash('sha256',implode(':',[$gift->id,$gift->savings_goal_id,$gift->monthly_plan_id,
            $gift->amount_piastres,$gift->contributed_on,$gift->getRawOriginal('updated_at'),$planVersion]));
    }

    public static function change(int $selected,int $previous): array {
        $difference=$selected-$previous;
        $percent=$previous>0 ? round(100*$difference/$previous,1) : null;
        if($difference!==0 && $percent===0.0) $percent='<0.1%';
        return compact('difference','percent');
    }
}
