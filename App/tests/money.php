<?php
require __DIR__.'/../vendor/autoload.php';
use App\BudgetCalculator as Calc;
use App\ExpenseCsv;
use App\Models\{MonthlyPlan,GoalContribution};
use App\Planning;
use Carbon\CarbonImmutable;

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

$exhausted=plan(20000,[]);
$exhausted->id=1;
$exhausted->setRelation('entries',collect([['category'=>['kind'=>'expense'],'amount_piastres'=>13000,'uses_reserve'=>true]]));
$exhausted->reserve_piastres=10000;
$before=Calc::summary($exhausted,10);
$exhausted->reserve_piastres=12000;
$after=Calc::summary($exhausted,10);
foreach([$before,$after] as $state){
    same($state['cash'],7000);
    same($state['reserve'],0);
    same($state['free'],7000);
    same($state['daily'],700);
}
same($after['version']!==$before['version'],true);
same($after['version'],Calc::version($exhausted,7000,0,10));
echo "PASS configured reserve changes version even when both reserves are exhausted\n";

foreach([0=>'0.00',5=>'0.05',50=>'0.50',12505=>'125.05',12550=>'125.50',
    120000=>'1200.00',9999999999=>'99999999.99',-5=>'-0.05',-12550=>'-125.50'] as $amount=>$expected){
    same(ExpenseCsv::amount($amount),$expected);
    same(Calc::decimal($amount),$expected);
    if($amount>=0) same(Calc::piastres(Calc::decimal($amount)),$amount);
}
foreach(['=SUM(1,2)','  +cmd',"\ttext","\rtext"," \t\r-1",' @name'] as $text){
    same(ExpenseCsv::text($text),"'".$text);
}
foreach(['','Lunch, "books"','  Normal',"One\nTwo"] as $text) same(ExpenseCsv::text($text),$text);
same(Calc::change(120000,10000),['difference'=>110000,'percent'=>1100.0]);
same(Calc::change(20000,340000),['difference'=>-320000,'percent'=>-94.1]);
same(Calc::change(10000,10001),['difference'=>-1,'percent'=>'<0.1%']);
same(Calc::change(10001,10000),['difference'=>1,'percent'=>'<0.1%']);
same(Calc::change(10000,10000),['difference'=>0,'percent'=>0.0]);
same(Calc::change(10005,10000),['difference'=>5,'percent'=>0.1]);
same(Calc::change(0,0),['difference'=>0,'percent'=>null]);
same(Calc::change(500,-100),['difference'=>600,'percent'=>null]);
same(Calc::change(-600,-100),['difference'=>-500,'percent'=>null]);
echo "PASS exact CSV decimals, spreadsheet text safety and comparison baselines\n";

foreach([['monthly','2027-01-31','2027-02-28','2027-03-31'],['yearly','2024-02-29','2027-02-28','2028-02-29']] as [$frequency,$starts,$due,$expected]){
    same(App\StudentDay::nextDate((object)compact('frequency','starts'),CarbonImmutable::parse($due))->toDateString(),$expected);
}
echo "PASS month-end and leap-year schedule anchors\n";

// Cairo skipped midnight on April 24. Both calendar dates still count toward a goal.
foreach([
    ['2026-04-24','2026-04-25',2,5000,10000],
    ['2026-04-25','2026-04-24',0,null,null],
    ['2026-04-24','2026-04-24',1,10000,10000],
    ['2026-04-24','2026-05-02',9,1112,7778],
    ['2028-02-28','2028-03-01',3,3334,10000],
] as [$start,$deadline,$days,$perDay,$perWeek]){
    $pace=Planning::goalPace(CarbonImmutable::parse($start,'Africa/Cairo'),$deadline,10000);
    same($pace['days'],$days);
    same($pace['perDay'],$perDay);
    same($pace['perWeek'],$perWeek);
}
echo "PASS inclusive goal dates, Cairo clock change, overdue status and savings pace\n";
