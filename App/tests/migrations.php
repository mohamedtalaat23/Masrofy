<?php
// Verify that a rollback can succeed on a pristine installation and refuses to
// discard data. All operations run against an independent in-memory database.
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\{Artisan,DB,Schema};

config(['database.connections.audit'=>[
    'driver'=>'sqlite',
    'database'=>':memory:',
    'foreign_key_constraints'=>true,
]]);
DB::setDefaultConnection('audit');
if(DB::connection()->getDatabaseName()!==':memory:' || DB::connection()->getDriverName()!=='sqlite'){
    throw new RuntimeException('Expected an isolated SQLite database.');
}
function verify(bool $condition,string $message): void {
    if(!$condition) throw new RuntimeException($message);
}
function migrate(): void {
    verify(Artisan::call('migrate',['--database'=>'audit','--force'=>true])===0,Artisan::output());
}
function rollBackOne(?string $expected=null): void {
    try{
        $result=Artisan::call('migrate:rollback',['--database'=>'audit','--step'=>1,'--force'=>true]);
        $output=Artisan::output();
    } catch(Throwable $error){
        $result=1;
        $output=$error->getMessage();
    }
    if($expected===null){
        verify($result===0,$output);
    } else {
        verify($result!==0 && str_contains($output,$expected),"Unexpected rollback result: $output");
    }
}

migrate();
rollBackOne();
verify(!Schema::hasTable('write_receipts'),'Pristine receipt rollback failed');
rollBackOne();
verify(!Schema::hasColumn('transactions','edit_version'),'Pristine edit-version rollback failed');
rollBackOne();
verify(!Schema::hasTable('category_limits'),'Pristine category limits rollback failed');
rollBackOne();
verify(!Schema::hasColumn('schedules','submission_key'),'Pristine safeguard rollback failed');
rollBackOne();
verify(!Schema::hasTable('schedules'),'Pristine student tool rollback failed');
rollBackOne();
verify(!Schema::hasColumn('goal_contributions','deleted_at'),'Pristine savings rollback failed');
rollBackOne();
verify(!Schema::hasColumn('savings_goals','archived_at'),'Pristine archive rollback failed');
migrate();
echo "PASS clean installation can roll back and reapply feature migrations\n";

$user=DB::table('users')->insertGetId(['name'=>'Student','email'=>'fixture@example.invalid','password'=>'unused']);
$plan=DB::table('monthly_plans')->insertGetId([
    'user_id'=>$user,'month_start'=>'2026-12-01','opening_piastres'=>100000,'reserve_piastres'=>0,
]);
$goal=DB::table('savings_goals')->insertGetId(['user_id'=>$user,'name'=>'Goal','target_piastres'=>10000]);
$gift=DB::table('goal_contributions')->insertGetId([
    'savings_goal_id'=>$goal,'monthly_plan_id'=>$plan,'amount_piastres'=>5000,
    'contributed_on'=>'2026-12-22','submission_key'=>'11111111-1111-4111-8111-111111111111',
]);

$creationKey='33333333-3333-4333-8333-333333333333';
$past=DB::table('monthly_plans')->insertGetId([
    'user_id'=>$user,'month_start'=>'2026-11-01','opening_piastres'=>1000,'reserve_piastres'=>0,
]);
DB::table('write_receipts')->insert(['monthly_plan_id'=>$past,'action'=>'entry','submission_key'=>$creationKey]);
rollBackOne('Cannot roll back write receipts');
verify(DB::table('write_receipts')->count()===1,'Active receipt was lost');
DB::table('monthly_plans')->where('id',$past)->delete();
verify(DB::table('write_receipts')->count()===0,'Deleting a plan failed to remove its receipts');
rollBackOne();
echo "PASS rollback protects receipts and deleting the plan clears them\n";
$entry=DB::table('transactions')->insertGetId([
    'monthly_plan_id'=>$plan,'category_id'=>1,'amount_piastres'=>500,
    'entry_date'=>'2026-12-22','submission_key'=>$creationKey,
]);
rollBackOne();
migrate();
$legacy=App\Models\Transaction::findOrFail($entry);
rollBackOne(); // write receipts
verify($legacy->editVersion()===$creationKey && $legacy->amount_piastres===500,'Upgrade changed a legacy transaction');
$editVersion='44444444-4444-4444-8444-444444444444';
$legacy->forceFill(['edit_version'=>$editVersion])->save();
rollBackOne('Cannot roll back transaction edit versions');
verify($legacy->fresh()->editVersion()===$editVersion,'Rollback changed an active edit version');
$legacy->forceFill(['edit_version'=>null])->save();
rollBackOne();
echo "PASS additive transaction migration preserves legacy rows and guards active versions\n";

DB::table('category_limits')->insert(['monthly_plan_id'=>$plan,'category_id'=>1,'amount_piastres'=>5000]);
rollBackOne('Cannot roll back category limits and email verification');
verify(DB::table('category_limits')->where('monthly_plan_id',$plan)->value('amount_piastres')==5000,'Limit was lost');
DB::table('category_limits')->delete();
DB::table('users')->where('id',$user)->update(['verification_required'=>true]);
rollBackOne('Cannot roll back category limits and email verification');
DB::table('users')->where('id',$user)->update(['verification_required'=>false]);
rollBackOne();
echo "PASS limits and email verification rollback protects active data\n";

rollBackOne();
$schedule=DB::table('schedules')->insertGetId([
    'user_id'=>$user,'category_id'=>1,'amount'=>2500,'frequency'=>'daily',
    'starts'=>'2026-12-22','next_due'=>'2026-12-23',
]);
migrate();
rollBackOne(); // write receipts
rollBackOne(); // transaction edit versions
rollBackOne(); // category limits and email verification
verify(DB::table('schedules')->where('id',$schedule)->value('amount')==2500,'Legacy schedule changed');
verify(DB::table('schedules')->where('id',$schedule)->value('submission_key')===null,'Legacy schedule token should be empty');
$token='22222222-2222-4222-8222-222222222222';
DB::table('schedules')->where('id',$schedule)->update(['submission_key'=>$token]);
rollBackOne('Cannot roll back schedule and demo safeguards');
verify(DB::table('schedules')->where('id',$schedule)->value('submission_key')===$token,'Rollback changed a token');
DB::table('schedules')->where('id',$schedule)->update(['submission_key'=>null]);
DB::table('users')->where('id',$user)->update(['legacy_demo_day'=>'2026-12-22']);
rollBackOne('Cannot roll back schedule and demo safeguards');
verify(DB::table('users')->where('id',$user)->value('legacy_demo_day')==='2026-12-22','Rollback changed the demo date');
DB::table('users')->where('id',$user)->update(['legacy_demo_day'=>null]);
rollBackOne();
verify(DB::table('schedules')->where('id',$schedule)->exists(),'Safe rollback removed a legacy schedule');
echo "PASS additive upgrade preserves prior schedules and guards tokens and legacy dates\n";

rollBackOne('Cannot roll back student tools while schedules contains data');
verify(DB::table('schedules')->where('id',$schedule)->exists(),'Schedule disappeared');
DB::table('schedules')->where('id',$schedule)->delete();
DB::table('savings_goals')->where('id',$goal)->update(['deadline'=>'2027-01-01']);
rollBackOne('Cannot roll back student tools');
verify(DB::table('savings_goals')->where('id',$goal)->value('deadline')==='2027-01-01','Deadline disappeared');
DB::table('savings_goals')->where('id',$goal)->update(['deadline'=>null]);
DB::table('guides')->insert(['monthly_plan_id'=>$plan,'day'=>'2026-12-22','amount'=>10000]);
rollBackOne('Cannot roll back student tools while guides contains data');
verify(DB::table('guides')->count()===1,'Guide was deleted');
DB::table('guides')->where('monthly_plan_id',$plan)->delete();
DB::table('alerts')->insert(['user_id'=>$user,'kind'=>'balance','event_key'=>'test','day'=>'2026-12-22']);
rollBackOne('Cannot roll back student tools while alerts contains data');
verify(DB::table('alerts')->count()===1,'Alert was deleted');
DB::table('alerts')->where('user_id',$user)->delete();
rollBackOne();
echo "PASS student tool rollback refuses schedules, deadlines, guide snapshots and alerts\n";

DB::table('goal_contributions')->where('id',$gift)->update(['deleted_at'=>'2026-12-22 12:00:00']);
DB::table('savings_goals')->where('id',$goal)->update(['deleted_at'=>'2026-12-22 12:00:00']);
rollBackOne('Cannot roll back savings deletion');
verify(Schema::hasColumn('goal_contributions','deleted_at'),'Soft-delete field removed');
verify(DB::table('goal_contributions')->whereNull('deleted_at')->sum('amount_piastres')==0,'Removed savings resurrected');
verify(DB::table('savings_goals')->whereNull('deleted_at')->count()===0,'Removed goal resurrected');
DB::table('goal_contributions')->where('id',$gift)->update(['deleted_at'=>null]);
DB::table('savings_goals')->where('id',$goal)->update(['deleted_at'=>null]);
DB::table('password_reset_tokens')->insert(['email'=>'fixture@example.invalid','token'=>'unused']);
rollBackOne('Cannot roll back password recovery while reset tokens exist');
verify(DB::table('password_reset_tokens')->count()===1,'Reset token removed');
DB::table('password_reset_tokens')->where('email','fixture@example.invalid')->delete();
rollBackOne();
verify(DB::table('goal_contributions')->where('id',$gift)->value('amount_piastres')==5000,'Safe rollback changed saved money');
echo "PASS soft-deleted savings and reset tokens are protected, with a safe rollback for unused features\n";
DB::table('savings_goals')->where('id',$goal)->update(['target_piastres'=>5000,'archived_at'=>'2026-12-22 12:00:00']);
rollBackOne('Cannot roll back goal archives');
verify(DB::table('savings_goals')->where('id',$goal)->value('archived_at')==='2026-12-22 12:00:00','Archive marker lost');
DB::table('savings_goals')->where('id',$goal)->update(['archived_at'=>null]);
rollBackOne();
migrate();
verify(Schema::hasColumn('savings_goals','archived_at') && Schema::hasTable('write_receipts'),'Feature reapplication failed');
echo "PASS archived goals prevent rollback and restored goals allow a safe downgrade\n";
