<?php
// Exercises the new features without touching a real account, database or mail server.
require __DIR__.'/../vendor/autoload.php';

use App\Models\User;
use App\StudentDay;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan,Auth,Cache,DB,Mail,URL};
use Illuminate\Support\Str;

$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app->instance('env','testing');
config(['database.connections.planning'=>['driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true],
    'session.driver'=>'array','cache.default'=>'array','mail.default'=>'array','app.demo'=>true,'app.debug'=>false,
    'app.key'=>'base64:'.base64_encode(random_bytes(32)),'app.url'=>'http://localhost']);
DB::setDefaultConnection('planning');
if(DB::connection()->getDatabaseName()!==':memory:' || Artisan::call('migrate',['--database'=>'planning','--force'=>true])) throw new RuntimeException('Test database initialization failed.');
\Carbon\CarbonImmutable::setTestNow('2026-12-22 12:00:00');
$kernel=$app->make(Kernel::class);
$cookies=[];

function check($condition,string $message): void { if(!$condition) throw new RuntimeException($message); }
function visit(string $path,array $form=[],int $status=200){
    global $kernel,$cookies;
    Auth::forgetGuards();
    $request=Request::create(str_starts_with($path,'http')?$path:'http://localhost'.$path,$form?'POST':'GET',$form,$cookies,[],['HTTP_REFERER'=>'http://localhost/settings']);
    $response=$kernel->handle($request);
    foreach($response->headers->getCookies() as $cookie) $cookies[$cookie->getName()]=$cookie->getValue();
    $kernel->terminate($request,$response);
    check($response->getStatusCode()===$status,"Unexpected HTTP status: ".$response->getStatusCode()." (expected $status)");
    return $response;
}
function form(string $page,string $selector): array {
    $document=new DOMDocument();
    $document->loadHTML(visit($page)->getContent(),LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xpath=new DOMXPath($document);
    $data=[];
    foreach($xpath->query($selector.'/descendant::input[@type="hidden"]') as $input) $data[$input->getAttribute('name')]=$input->getAttribute('value');
    check(isset($data['_token']),'Missing form token');
    return $data;
}
function mailLink(string $kind,string $address): string {
    $transport=Mail::mailer('array')->getSymfonyTransport();
    foreach($transport->messages()->reverse() as $message){
        $original=$message->getOriginalMessage();
        if($original->getTo()[0]->getAddress()===$address && preg_match('~http://localhost/'.$kind.'/[^\s]+~',$original->getTextBody(),$match)) return $match[0];
    }
    throw new RuntimeException('Expected test email not found.');
}

$resetHeaders=visit('/reset-password/test-only')->headers;
check($resetHeaders->get('Referrer-Policy')==='no-referrer' && $resetHeaders->hasCacheControlDirective('no-store'),
    'Reset pages must keep the reset link private.');

// The unique index can win a race after the registration validator has already read.
User::creating(static function (User $student) {
    if ($student->email==='registration-race@example.test') {
        DB::table('users')->insert(['name'=>'First student','email'=>$student->email,'password'=>'unused']);
    }
});
$attempt=form('/register','//form[@method="post"]');
visit('/register',$attempt+['name'=>'Second student','email'=>'registration-race@example.test',
    'password'=>'LongPrivateTestPassword','password_confirmation'=>'LongPrivateTestPassword'],302);
check(str_contains(visit('/register')->getContent(),'email has already been taken'),'A concurrent signup needs ordinary email validation.');
check(!Auth::check() && User::where('email','registration-race@example.test')->sole()->name==='First student',
    'A conflicting registration must leave the first account intact and the second visitor signed out.');
echo "PASS email collision between validation and registration\n";

$email='student@example.test';
$password='LongPrivateTestPassword';
$register=form('/register','//form[@method="post"]');
$result=visit('/register',$register+['name'=>'Student','email'=>$email,'password'=>$password,'password_confirmation'=>$password],302);
check(str_ends_with($result->headers->get('Location'),'/verify-email'),'Registration must await verification');
check(str_ends_with(visit('/',[],302)->headers->get('Location'),'/verify-email'),'Unverified account can reach budget');
check(str_contains(visit('/verify-email')->getContent(),'Resend verification email'),'Verification page is missing');
$link=mailLink('verify-email',$email);
visit($link.'&tampered=1',[],403);
$registered=User::where('email',$email)->firstOrFail();
$expired=URL::temporarySignedRoute('verification.verify',now()->subMinute(),['id'=>$registered->id,'hash'=>sha1($email)],absolute:false);
$failure=visit($expired,[],403);
check(str_contains($failure->getContent(),'href="/verify-email"') && str_contains($failure->getContent(),'invalid or expired'),
    'Expired link must offer a way to request another verification email');
check(!$registered->fresh()->hasVerifiedEmail(),'Expired link verified an account');
visit($link,[],302);
check(User::where('email',$email)->firstOrFail()->hasVerifiedEmail(),'Email was not verified');
visit('/plan');
echo "PASS registration, actual verification message, signed URL, tampering and access gate\n";

$user=User::where('email',$email)->firstOrFail();
$old=$user->plans()->create(['month_start'=>'2026-11-01','opening_piastres'=>50000,'reserve_piastres'=>0]);
check(str_contains(visit('/reports')->getContent(),'November 2026'),'Missing latest report before current setup');
visit('/reports?month=2026-10-01',[],404);
visit('/reports?format=csv',[],404);
$empty=visit('/transactions')->getContent();
check(str_contains($empty,'This month has no transactions.') && !str_contains($empty,'>Add a transaction</a>'),
    'Read-only history should not invite writing to the past');
echo "PASS latest historical report, explicit month and empty history before setup\n";

$stale=form('/plan','//form[@id="monthly-plan"]');
$stale['month']='2026-11-01';
$redirect=visit('/plan',$stale+['opening'=>'100','reserve'=>'0'],302);
$next=parse_url($redirect->headers->get('Location'),PHP_URL_PATH) ?: '/';
if ($next==='/') $next=parse_url(visit('/',[],302)->headers->get('Location'),PHP_URL_PATH);
check($next==='/plan' && str_contains(visit($next)->getContent(),'The month changed.'),
    'The month-change notice must survive navigation when a new plan has not yet been created.');
check(!$user->plans()->where('month_start','2026-12-01')->exists(),'An old form created a new monthly plan.');
echo "PASS stale-month warning survives setup redirect\n";

// A failed carry choice must not turn into manual opening cash for the following month.
$setup=form('/plan','//form[@id="monthly-plan"]');
check(isset($setup['prior_version']),'Missing November rollover option');
visit('/plan',$setup+['rollover'=>'carry','reserve'=>'25','label'=>''],302);
\Carbon\CarbonImmutable::setTestNow('2027-01-01 00:00:01');
$newMonth=visit('/plan')->getContent();
check(str_contains($newMonth,'The month changed.') && !str_contains($newMonth,'value="500.00"') &&
    !str_contains($newMonth,'value="25"'),'A rejected plan carried amounts into a different unplanned month.');
\Carbon\CarbonImmutable::setTestNow('2026-12-22 12:00:00');
echo "PASS rejected rollover drafts stay in their original month\n";

$plan=$user->plans()->create(['month_start'=>'2026-12-01','opening_piastres'=>100000,'reserve_piastres'=>30000,'reserve_label'=>'Transport']);
$other=User::create(['name'=>'Other','email'=>'other@example.test','password'=>'unused']);
$foreign=$other->plans()->create(['month_start'=>'2026-10-01','opening_piastres'=>90000,'reserve_piastres'=>0]);
$privateCategory=DB::table('categories')->insertGetId(['name'=>'Private','kind'=>'expense','user_id'=>$other->id]);
$old->entries()->create(['category_id'=>1,'amount_piastres'=>1234,'entry_date'=>'2026-11-15','note'=>'Past lunch','submission_key'=>Str::uuid()]);
visit('/'); // Records the starting guide before new spending.
$plan->entries()->create(['category_id'=>1,'amount_piastres'=>5000,'entry_date'=>'2026-12-22','note'=>'Food today','submission_key'=>Str::uuid()]);
$plan->entries()->create(['category_id'=>2,'amount_piastres'=>32000,'entry_date'=>'2026-12-22','uses_reserve'=>true,'note'=>'Transport','submission_key'=>Str::uuid()]);
$entry=$plan->entries()->firstOrFail();
$edit=form('/entry?id='.$entry->id,'//form[@id="entry"]');
$altered=array_replace($edit,['id'=>$entry->id.'x','amount'=>'1','category'=>'1','date'=>'2026-12-22']);
visit('/entry',$altered,404);
check($entry->fresh()->amount_piastres===$entry->amount_piastres,'Invalid identifiers must never be converted to an owned record.');
echo "PASS malformed identifiers cannot edit a different record\n";

$foodForm=fn()=>form('/limits','//form[@action="/tools/limit"][input[@name="category" and @value="1"]]');
$foodLimit=fn()=>DB::table('category_limits')->where('monthly_plan_id',$plan->id)->where('category_id',1)->value('amount_piastres');
$limit=$foodForm();
visit('/tools/limit',$limit+['amount'=>'40'],302);
check($foodLimit()===4000,'Limit was not persisted');
visit('/tools/limit',$limit+['amount'=>'40'],302);
check(str_contains(visit('/limits')->getContent(),'Category limit updated.') && $foodLimit()===4000,'An exact retry should succeed');
visit('/tools/limit',$limit+['amount'=>'80'],302);
check($foodLimit()===4000,'A stale creation form replaced a new limit');
$edit=$foodForm();
visit('/tools/limit',$edit+['amount'=>'70'],302);
check($foodLimit()===7000,'A fresh limit edit should succeed');
foreach(['50','0'] as $amount){
    visit('/tools/limit',$edit+['amount'=>$amount],302);
    check($foodLimit()===7000 && str_contains(visit('/limits')->getContent(),'This category limit changed.'),
        'A stale edit or deletion should leave the latest limit intact and show a warning');
}
$clear=$foodForm();
visit('/tools/limit',$clear+['amount'=>'0'],302);
check(!DB::table('category_limits')->where('monthly_plan_id',$plan->id)->exists(),'Zero did not remove the limit');
visit('/tools/limit',$clear+['amount'=>'70'],302);
check($foodLimit()===null,'An old form restored a deleted limit');
unset($limit['prior_limit']); // Existing clients can still submit the original form.
visit('/tools/limit',$limit+['amount'=>'40'],302);
check($foodLimit()===4000,'The legacy form no longer saves a limit');
visit('/tools/limit',array_replace($limit,['category'=>$privateCategory,'amount'=>'99']),404);
visit('/tools/limit',array_replace($limit,['category'=>7,'amount'=>'99']),404);
echo "PASS category limit retries, stale creations, edits and deletions, and legacy form submissions\n";
DB::table('schedules')->insert(['user_id'=>$user->id,'category_id'=>1,'amount'=>1000,'frequency'=>'weekly','starts'=>'2026-12-22','next_due'=>'2026-12-22','submission_key'=>Str::uuid()]);
DB::table('schedules')->insert(['user_id'=>$user->id,'category_id'=>7,'amount'=>2500,'frequency'=>'monthly','starts'=>'2026-12-28','next_due'=>'2026-12-28','submission_key'=>Str::uuid()]);
$home=visit('/')->getContent();
foreach(['Today\'s spending','70 EGP','0 EGP','10 EGP over limit','Projected closing cash','63','Expected expenses','20 EGP'] as $text) check(str_contains($home,$text),'Missing dashboard figure: '.$text);
$plan->load('entries.category','contributions');
$summary=App\BudgetCalculator::summary($plan,10);
$today=App\Planning::today($plan,App\StudentDay::date($user),$summary);
check($today['guide']===7000 && $today['spent']===7000 && $today['total']===37000 && $today['left']===0,'Reserve-aware daily spending is incorrect');
$forecast=App\Planning::forecast($user,App\StudentDay::date($user),$summary);
check($forecast['income']===2500 && $forecast['expense']===2000 && $forecast['cash']===63500 && $forecast['free']===63500,'Forecast is incorrect');
$skip=form('/recurring','//form[@action="/tools/skip"]');
visit('/tools/skip',$skip,302);
check(App\Planning::forecast($user,App\StudentDay::date($user),$summary)['expense']===1000,'Skipped occurrence remained in forecast');
visit('/tools/skip',$skip,302);
check(str_contains(visit('/recurring')->getContent(),'This entry is no longer pending.') &&
    DB::table('occurrences')->where('id',$skip['id'])->value('status')==='skipped','Retry changed the skipped entry');
$history=visit('/transactions?month=2026-11-01')->getContent();
check(str_contains($history,'Past lunch') && !str_contains($history,'Food today') && !str_contains($history,'Edit Past lunch'),'Historical rows are wrong');
visit('/transactions?month='.$foreign->month_start,[],404);
echo "PASS private limits, reserve-aware spending, schedule forecast and historical month isolation\n";

// Account profile email changes require a fresh verification link.
$profile=form('/settings','//form[@action="/settings/profile"]');
$newEmail='new@example.test';
visit('/settings/profile',$profile+['name'=>'Student','email'=>$newEmail,'current_password'=>$password],302);
visit($link,[],403);
visit(mailLink('verify-email',$newEmail),[],302);
check(User::whereKey($user->id)->firstOrFail()->hasVerifiedEmail(),'New address was not verified');

$custom=DB::table('categories')->insertGetId(['name'=>'My category','kind'=>'expense','user_id'=>$user->id]);
$goal=$user->goals()->create(['name'=>'Removed goal','target_piastres'=>10000]);
$gift=$goal->contributions()->create(['monthly_plan_id'=>$plan->id,'amount_piastres'=>1000,'contributed_on'=>'2026-12-22','submission_key'=>Str::uuid()]);
$gift->delete();
$goal->delete();
$receipt=(string) Str::uuid();
DB::table('write_receipts')->insert(['monthly_plan_id'=>$plan->id,'action'=>'goal','submission_key'=>$receipt]);
DB::table('password_reset_tokens')->insert(['email'=>$newEmail,'token'=>'private-test-reset-token','created_at'=>now()]);

$export=form('/settings','//form[@action="/settings/export"]');
visit('/settings/export',$export+['current_password'=>'wrong'],302);
DB::enableQueryLog();
$response=visit('/settings/export',$export+['current_password'=>$password]);
$exportQueries=DB::getQueryLog();
DB::disableQueryLog();
check($response->headers->hasCacheControlDirective('private') && $response->headers->hasCacheControlDirective('no-store'),
    'Account exports must stay out of shared and private caches.');
$json=json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR);
$categories=array_column($json['categories'],'id');
sort($categories);
check($categories===[1,2,7,$custom],'Export must include private and referenced standard categories only.');
foreach ($exportQueries as $query) {
    if (str_contains($query['query'],'from "categories"')) {
        check(count($query['bindings'])<=4,'Expected at most one owner and three distinct category IDs in the export query.');
    }
}
echo "PASS account export bounds category queries and includes only owned or referenced categories\n";
check(count($json['transactions'])===3 && count($json['category_limits'])===1 && count($json['recurring_schedules'])===2,'Export misses data');
check($json['savings_goals'][0]['deleted_at']!==null && $json['goal_contributions'][0]['deleted_at']!==null && count($json['recurring_occurrences'])===1,'Export misses historical personal data');
check(!isset($json['profile']['password']) && !array_key_exists('submission_key',$json['transactions'][0]) &&
    !isset($json['write_receipts']) && !str_contains($response->getContent(),$receipt) &&
    !array_key_exists('edit_version',$json['transactions'][0]) && !str_contains($response->getContent(),'other@example.test') &&
    !str_contains($response->getContent(),'private-test-reset-token'),'Export exposed private or authentication data');
check(str_contains($response->headers->get('Content-Disposition'),'attachment'),'Export is not a download');
$schedule=DB::table('schedules')->where('user_id',$user->id)->where('category_id',1)->value('id');
$foreignSchedule=DB::table('schedules')->insertGetId(['user_id'=>$other->id,'category_id'=>1,'amount'=>1000,
    'frequency'=>'weekly','starts'=>'2026-12-22','next_due'=>'2026-12-29']);
$confirmed=DB::table('occurrences')->insertGetId(['schedule_id'=>$schedule,'due'=>'2026-12-15','status'=>'confirmed']);
$future=DB::table('occurrences')->insertGetId(['schedule_id'=>$schedule,'due'=>'2026-12-29']);
$private=DB::table('occurrences')->insertGetId(['schedule_id'=>$foreignSchedule,'due'=>'2026-12-22']);
visit('/tools/skip',array_replace($skip,['id'=>$confirmed]),302);
check(str_contains(visit('/recurring')->getContent(),'This entry is no longer pending.') &&
    DB::table('occurrences')->where('id',$confirmed)->value('status')==='confirmed','A stale skip changed a confirmed entry');
foreach([$future,$private,$private+1,[$skip['id']],$skip['id'].'x'] as $id){
    visit('/tools/skip',array_replace($skip,['id'=>$id]),404);
}
check(DB::table('occurrences')->whereIn('id',[$future,$private])->where('status','pending')->count()===2,
    'Skipping must respect due dates and schedule ownership');
visit('/tools/stop',array_replace($skip,['id'=>$schedule.'x']),404);
check(DB::table('schedules')->where('id',$schedule)->value('next_due')==='2026-12-29','Malformed identifier stopped a schedule');
echo "PASS repeated skips, stale confirmation, due dates, ownership and malformed identifiers\n";
$delete=form('/settings','//form[@action="/settings/delete"]');
visit('/settings/delete',$delete+['current_password'=>$password],302);
check(User::whereKey($user->id)->exists(),'Deletion occurred without confirmation');
visit('/settings/delete',$delete+['current_password'=>'wrong','confirm_delete'=>'1'],302);
check(User::whereKey($user->id)->exists(),'Deletion occurred without correct password');
visit('/settings/delete',$delete+['current_password'=>$password,'confirm_delete'=>'1'],302);
check(!User::whereKey($user->id)->exists() && !DB::table('monthly_plans')->where('user_id',$user->id)->exists() && !DB::table('category_limits')->where('monthly_plan_id',$plan->id)->exists(),'Account deletion was incomplete');
check(User::whereKey($other->id)->exists() && $other->plans()->count()===1,'Deletion touched another account');
check(!DB::table('write_receipts')->where('monthly_plan_id',$plan->id)->exists(),'Deletion left submission receipts');
check(!DB::table('categories')->where('id',$custom)->exists() && !DB::table('savings_goals')->where('id',$goal->id)->exists() && !DB::table('goal_contributions')->where('id',$gift->id)->exists() && !DB::table('password_reset_tokens')->where('email',$newEmail)->exists(),'Deletion left private records');
check(DB::table('categories')->where('id',$privateCategory)->exists(),'Deletion touched another private category');
$tokens=DB::table('password_reset_tokens');
$tokens->insert([
    ['email'=>'expired@example.test','token'=>'expired','created_at'=>now()->subDays(2)],
    ['email'=>'valid@example.test','token'=>'active','created_at'=>now()],
]);
Cache::forget('expired-reset-cleanup');
visit('/login');
check($tokens->pluck('token')->all()===['active'],'Visit cleanup must retain only current resets');
$tokens->insert(['email'=>'expired@example.test','token'=>'expired','created_at'=>now()->subDays(2)]);
check(Artisan::call('masrofy:daily')===0 && Cache::has('masrofy:last-maintenance'),'Maintenance status not recorded');
check($tokens->pluck('token')->all()===['active'],'Maintenance must retain only current resets');
echo "PASS re-verification, password-protected export, confirmed deletion, and maintenance status\n";

$quiet=User::create(['email'=>'quiet@example.test','name'=>'Quiet','password'=>'unused']);
$quiet->forceFill(['alert_preferences'=>[
    'goal'=>['enabled'=>false,'value'=>7],'due'=>['enabled'=>false,'value'=>3],
]])->save();
$quiet->goals()->create(['name'=>'Book','deadline'=>'2026-12-22','target_piastres'=>10000]);
$daily=DB::table('schedules')->insertGetId(['user_id'=>$quiet->id,'category_id'=>1,'amount'=>1000,
    'frequency'=>'daily','starts'=>'2026-12-21','next_due'=>'2026-12-21']);
DB::flushQueryLog();
DB::enableQueryLog();
$warnings=StudentDay::sync($quiet);
$reads=array_filter(DB::getQueryLog(),fn($q)=>preg_match('/from "(savings_goals|occurrences)"/i',$q['query']));
DB::disableQueryLog();
check(!$warnings && !$reads,'Muted reminders should not read pending items or goals for alerts.');
check(StudentDay::pending($quiet)->count()===2 &&
    DB::table('schedules')->where('id',$daily)->value('next_due')==='2026-12-23',
    'Muting reminders must still create the due entries and advance the schedule.');
echo "PASS muted reminders skip alert reads and still advance recurring entries\n";
