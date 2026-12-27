<?php
// All date, notification and performance checks use a fresh in-memory database.
require __DIR__.'/../vendor/autoload.php';
use App\{BudgetCalculator,Planning,StudentDay};
use App\Http\Controllers\Budget;
use App\Models\{GoalContribution,Transaction,User};
use Carbon\CarbonImmutable as Date;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan,DB};
use Illuminate\Support\Str;

$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.connections.sync_test'=>['driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true]]);
DB::setDefaultConnection('sync_test');
function expectSync(bool $condition,string $message): void {
    if(!$condition) throw new RuntimeException($message);
}
expectSync(DB::connection()->getDatabaseName()===':memory:' &&
    Artisan::call('migrate',['--database'=>'sync_test','--force'=>true])===0,'Cannot initialize sync database');

foreach(['2027-05-01'=>'2027-04-29','2027-10-30'=>'2027-10-28'] as $day=>$start){
    Date::setTestNow($day.' 12:00:00');
    $today=Date::today();
    $user=User::create(['name'=>'Student','email'=>$day.'@example.test','password'=>'unused']);
    $user->forceFill(['alert_preferences'=>['due'=>['enabled'=>true,'value'=>3]]])->save();
    $plan=$user->plans()->create(['month_start'=>$today->format('Y-m-01'),'opening_piastres'=>150000,'reserve_piastres'=>30000]);
    $schedule=DB::table('schedules')->insertGetId(['user_id'=>$user->id,'category_id'=>1,'amount'=>1000,
        'starts'=>$start,'next_due'=>$start,'frequency'=>'daily','submission_key'=>Str::uuid()]);
    $days=$today->daysInMonth-$today->day+1;
    $summary=BudgetCalculator::summary($plan,$days);
    $active=StudentDay::sync($user);
    $due=collect($active)->where('kind','due')->pluck('subject');
    expectSync($due->count()===6 && str_starts_with($due->first(),$start) && str_starts_with($due[2],$day),
        'Overdue and due-today alerts must precede all three future reminders');
    expectSync(StudentDay::pending($user)->count()===3,'First sync missed a local date');
    $forecast=Planning::forecast($user,$today,$summary);
    expectSync($forecast['expense']===($days+2)*1000,'First forecast omitted or duplicated a payment');
    StudentDay::sync($user);
    expectSync(Planning::forecast($user,$today,$summary)===$forecast,'Repeated sync changed the forecast');
}
echo "PASS Cairo clock changes, complete reminder window, priority and first-visit forecast\n";

$plan->update(['extra_reserves'=>['rbooks'=>['name'=>'Books','amount'=>10000]]]);
foreach([['2027-10-01',20000,'main'],[$day,13000,'main'],[$day,5000,'rbooks'],[$day,1000,null]] as [$date,$amount,$key]){
    $plan->entries()->create(['category_id'=>1,'amount_piastres'=>$amount,'entry_date'=>$date,
        'uses_reserve'=>$key!==null,'reserve_key'=>$key==='main'?null:$key,'submission_key'=>Str::uuid()]);
}
$plan->entries()->create(['category_id'=>7,'amount_piastres'=>2000,'entry_date'=>$day,'submission_key'=>Str::uuid()]);
$goal=$user->goals()->create(['name'=>'Study','target_piastres'=>10000]);
$goal->contributions()->create(['monthly_plan_id'=>$plan->id,'amount_piastres'=>3000,'contributed_on'=>$day,'submission_key'=>Str::uuid()]);
$full=BudgetCalculator::summary($plan->fresh(['entries.category','contributions']),$days);
$grouped=BudgetCalculator::groupedSummary($plan,$days);
expectSync($grouped==$full && $full['free']===105000 && $full['spending'][$day]===4000,
    'Grouped and detailed calculations must agree including partial reserve coverage');
for($i=3;$i<=100;$i++){
    DB::table('occurrences')->insert(['schedule_id'=>$schedule,'due'=>$today->subDays($i)->toDateString()]);
}
StudentDay::sync($user);
DB::table('alerts')->where('user_id',$user->id)->update(['seen'=>true]);
DB::enableQueryLog();
StudentDay::sync($user);
$queries=collect(DB::getQueryLog())->pluck('query');
DB::disableQueryLog();
expectSync($queries->count()<25 && !$queries->contains(fn($sql)=>str_contains($sql,'into "alerts"')),
    'Synced pending entries must not add one query or repeated insert per reminder');
expectSync(!DB::table('alerts')->where('user_id',$user->id)->where('seen',false)->exists(),'Sync reset read flags');
expectSync(DB::table('guides')->where('monthly_plan_id',$plan->id)->value('amount')===$summary['daily'],'Original guide changed');
echo "PASS grouped balances, daily spending, stable guides and bounded alert queries\n";

// October's 12-month chart starts in November. May belongs only to the other user.
$months=[];
for($i=1;$i<=12;$i++){
    $start=$today->subMonthsNoOverflow($i)->format('Y-m-01');
    if($start==='2027-05-01') continue;
    $months[$start]=$user->plans()->create(['month_start'=>$start,'opening_piastres'=>100000,'reserve_piastres'=>500]);
}
$prior=$months['2027-09-01'];
$custom=DB::table('categories')->insertGetId(['user_id'=>$user->id,'name'=>'Lab fees','kind'=>'expense','retired'=>true]);
foreach([[1,102],[1,201],[$custom,157],[7,9999999999],[8,101]] as [$category,$amount]){
    $prior->entries()->create(['category_id'=>$category,'amount_piastres'=>$amount,'entry_date'=>'2027-09-02',
        'uses_reserve'=>$category===1,'submission_key'=>Str::uuid()]);
}
$archived=$user->goals()->create(['name'=>'Finished','target_piastres'=>200]);
$removed=$user->goals()->create(['name'=>'Removed','target_piastres'=>300]);
foreach([[$goal,120,false],[$archived,200,false],[$removed,300,false],[$goal,400,true]] as [$recipient,$amount,$deleted]){
    $gift=$recipient->contributions()->create(['monthly_plan_id'=>$prior->id,'amount_piastres'=>$amount,
        'contributed_on'=>'2027-09-02','submission_key'=>Str::uuid()]);
    if($deleted) $gift->delete();
}
$archived->forceFill(['archived_at'=>now()])->save();
$removed->delete();
$user->goals()->create(['name'=>'New','target_piastres'=>500]);
$priorFull=BudgetCalculator::summary($prior->fresh(['entries.category','contributions']),30);
$closing=BudgetCalculator::summary($plan->fresh(['entries.category','contributions']),1);

// Count model hydration too. A single eager-load query can still read every past entry.
$transactions=$contributions=0;
Transaction::retrieved(function() use(&$transactions){ $transactions++; });
GoalContribution::retrieved(function() use(&$contributions){ $contributions++; });
$request=Request::create('/reports');
$request->setUserResolver(fn()=>$user);
DB::flushQueryLog();
DB::enableQueryLog();
$report=(new Budget())->show($request,'reports')->getData();
$queryCount=count(DB::getQueryLog());
DB::disableQueryLog();
$analytics=$report['analytics'];
$history=$analytics['history'];
expectSync(count($history)===12 && array_key_first($history)==='2026-11' && array_key_last($history)==='2027-10'
    && $history['2027-05']===null && $history['2027-08']===[0,0,0,[]],'Missing, empty or out-of-range plan confused in history');
ksort($history['2027-09'][3]);
expectSync($history['2027-09']===[10000000100,460,620,[1=>303,$custom=>157]]
    && $history['2027-10']===[2000,39000,3000,[1=>39000]]
    && $analytics['labels'][$custom]===['Lab fees',true] && $analytics['labels'][1]===['Food',false],
    'Chart must preserve integer totals, archived savings and retired categories');
expectSync($analytics['bars']===[
    ['Reserve',null,30000,30000],['Reserve','Books',5000,10000],
    ['Goal','Study',3120,10000],['Goal','New',0,500],
],'Bars must preserve reserve coverage and active savings, including empty goals');
expectSync(count($analytics['daily'])===30 && $analytics['daily'][0]===['2027-10-01',0,3548,true]
    && $analytics['daily'][29]===[$day,4000,$summary['daily'],false],'Estimated or recorded daily guides changed');
foreach(['income','expenses','saved','free'] as $metric){
    expectSync($report['comparison'][$metric]['previous']===$priorFull[$metric]
        && $report['comparison'][$metric]['selected']===$full[$metric],"Comparison changed $metric");
}
expectSync($transactions===5 && $contributions===1 && $queryCount<=12,
    "Only selected-month details should load. Retrieved $transactions transactions and $contributions contributions in $queryCount queries");

Date::setTestNow('2027-11-01 12:00:00');
$request=Request::create('/plan');
$request->setUserResolver(fn()=>$user);
$carry=(new Budget())->show($request,'plan')->getData()['carry'];
expectSync($carry['cash']===$closing['cash'] && $carry['version']===$closing['version'] && $carry['slots']===$closing['slots']
    && $transactions===5 && $contributions===1,'Rollover must match the full ledger without reloading its models');
echo "PASS bounded report history, exact comparisons, goal totals and rollover\n";
