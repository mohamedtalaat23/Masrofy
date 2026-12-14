<?php
require __DIR__.'/../vendor/autoload.php';
use App\BudgetCalculator as Calc;
use App\Models\{MonthlyPlan,GoalContribution};
use Illuminate\Support\Collection;

function same($a,$b){
    if($a!==$b) throw new Exception("Expected $b and got $a");
}
function plan($opening,$values){
    $plan=new MonthlyPlan(['opening_piastres'=>$opening,'reserve_piastres'=>0]);
    $plan->setRelation('entries',collect());
    $plan->setRelation('contributions',collect($values)->map(fn($n)=>new GoalContribution(['amount_piastres'=>$n])));
    return $plan;
}
same(Calc::piastres('125.5'),12550);
same(Calc::piastres('0.01'),1);
same(Calc::egp(-101),'-1.01');
$dec=Calc::summary(plan(100000,[20000,10000]),1);
same($dec['free'],70000);
same($dec['daily'],70000);
$jan=Calc::summary(plan($dec['free'],[]),31);
same($jan['free'],70000);
same($jan['daily'],2258);
same(Calc::summary(plan(70000,[]),9)['daily'],7777);
echo "PASS decimal precision, last day, rollover and rounding\n";
