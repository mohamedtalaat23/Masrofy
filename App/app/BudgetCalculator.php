<?php
namespace App;
use App\Models\MonthlyPlan;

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
    public static function summary(MonthlyPlan $plan, int $days): array {
        $rows=$plan->entries;
        $income=$rows->where('category.kind','income')->sum('amount_piastres');
        $expenses=$rows->where('category.kind','expense')->sum('amount_piastres');
        $used=$rows->where('uses_reserve',true)->sum('amount_piastres');
        $saved=$plan->contributions->sum('amount_piastres');
        $cash=$plan->opening_piastres+$income-$expenses-$saved;
        $reserve=max(0,$plan->reserve_piastres-$used);
        $free=$cash-$reserve;
        $daily=intdiv(max(0,$free),$days);
        $version=hash('sha256',implode(':',[$plan->id,$cash,$reserve,$days]));
        return compact('income','expenses','used','saved','cash','reserve','free','daily','version','days');
    }
}
