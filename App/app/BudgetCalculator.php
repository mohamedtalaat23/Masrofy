<?php
namespace App;
use App\Models\{GoalContribution,MonthlyPlan};

class BudgetCalculator {
    // Parse the validated decimal string without a floating-point conversion.
    public static function piastres(string $input): int {
        [$pounds,$fraction]=array_pad(explode('.',$input),2,'');
        return 100*(int)$pounds+(int)str_pad($fraction,2,'0');
    }
    public static function egp(int $value): string {
        return ($value<0?'-':'').number_format(intdiv(abs($value),100)).
            ($value%100 ? '.'.str_pad(abs($value)%100,2,'0',STR_PAD_LEFT) : '');
    }
    public static function reserves(MonthlyPlan $plan, $rows): array {
        $slots=['main'=>['name'=>$plan->reserve_label,'amount'=>(int)$plan->reserve_piastres]]+($plan->extra_reserves??[]);
        foreach($slots as $key=>&$slot){
            $slot['used']=$rows->filter(fn($row)=>data_get($row,'uses_reserve') &&
                (data_get($row,'reserve_key')??'main')===$key)->sum('amount_piastres');
            $slot['left']=max(0,$slot['amount']-$slot['used']);
        }
        return $slots;
    }
    public static function summary(MonthlyPlan $plan, int $days): array {
        $rows=$plan->entries;
        $income=$rows->where('category.kind','income')->sum('amount_piastres');
        $expenses=$rows->where('category.kind','expense')->sum('amount_piastres');
        $used=$rows->where('uses_reserve',true)->sum('amount_piastres');
        $saved=$plan->contributions->sum('amount_piastres');
        $cash=$plan->opening_piastres+$income-$expenses-$saved;
        $slots=self::reserves($plan,$rows);
        $reserve=array_sum(array_column($slots,'left'));
        $free=$cash-$reserve;
        $daily=intdiv(max(0,$free),$days);
        $version=self::version($plan,$cash,$reserve,$days);
        return compact('slots','income','expenses','used','saved','cash','reserve','free','daily','version','days');
    }

    public static function version(MonthlyPlan $plan,int $cash,int $reserve,int $days): string {
        // Even an exhausted reserve can change the outcome of editing a tagged expense.
        return hash('sha256',implode(':',[$plan->id,$cash,$reserve,$plan->reserve_piastres,$days,
            $plan->opening_piastres,$plan->reserve_label,json_encode(self::reserves($plan,$plan->entries))]));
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
