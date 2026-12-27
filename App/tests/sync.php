<?php
// All date, notification and performance checks use a fresh in-memory database.
require __DIR__.'/../vendor/autoload.php';
use App\{BudgetCalculator,Planning,StudentDay};
use App\Models\User;
use Carbon\CarbonImmutable as Date;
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
