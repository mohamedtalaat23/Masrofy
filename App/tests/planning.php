<?php
// Exercises the new features without touching a real account, database or mail server.
require __DIR__.'/../vendor/autoload.php';

use App\Models\User;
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
$plan=$user->plans()->create(['month_start'=>'2026-12-01','opening_piastres'=>100000,'reserve_piastres'=>30000,'reserve_label'=>'Transport']);
$other=User::create(['name'=>'Other','email'=>'other@example.test','password'=>'unused']);
$foreign=$other->plans()->create(['month_start'=>'2026-10-01','opening_piastres'=>90000,'reserve_piastres'=>0]);
$privateCategory=DB::table('categories')->insertGetId(['name'=>'Private','kind'=>'expense','user_id'=>$other->id]);
$old->entries()->create(['category_id'=>1,'amount_piastres'=>1234,'entry_date'=>'2026-11-15','note'=>'Past lunch','submission_key'=>Str::uuid()]);
visit('/'); // Records the starting guide before new spending.
$plan->entries()->create(['category_id'=>1,'amount_piastres'=>5000,'entry_date'=>'2026-12-22','note'=>'Food today','submission_key'=>Str::uuid()]);
$plan->entries()->create(['category_id'=>2,'amount_piastres'=>32000,'entry_date'=>'2026-12-22','uses_reserve'=>true,'note'=>'Transport','submission_key'=>Str::uuid()]);
$limit=form('/limits','//form[@action="/tools/limit"][1]');
$limit['category']=1;
visit('/tools/limit',$limit+['amount'=>'40'],302);
check(DB::table('category_limits')->where('monthly_plan_id',$plan->id)->where('category_id',1)->value('amount_piastres')==4000,'Limit was not persisted');
visit('/tools/limit',$limit+['amount'=>'0'],302);
check(!DB::table('category_limits')->where('monthly_plan_id',$plan->id)->exists(),'Zero did not remove the limit');
visit('/tools/limit',$limit+['amount'=>'40'],302);
visit('/tools/limit',array_replace($limit,['category'=>$privateCategory,'amount'=>'99']),404);
visit('/tools/limit',array_replace($limit,['category'=>7,'amount'=>'99']),404);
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
DB::table('occurrences')->where('status','pending')->update(['status'=>'skipped']);
check(App\Planning::forecast($user,App\StudentDay::date($user),$summary)['expense']===1000,'Skipped occurrence remained in forecast');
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
$response=visit('/settings/export',$export+['current_password'=>$password]);
$json=json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR);
check(count($json['transactions'])===3 && count($json['category_limits'])===1 && count($json['recurring_schedules'])===2,'Export misses data');
check($json['savings_goals'][0]['deleted_at']!==null && $json['goal_contributions'][0]['deleted_at']!==null && count($json['recurring_occurrences'])===1,'Export misses historical personal data');
check(!isset($json['profile']['password']) && !array_key_exists('submission_key',$json['transactions'][0]) &&
    !isset($json['write_receipts']) && !str_contains($response->getContent(),$receipt) &&
    !array_key_exists('edit_version',$json['transactions'][0]) && !str_contains($response->getContent(),'other@example.test') &&
    !str_contains($response->getContent(),'private-test-reset-token'),'Export exposed private or authentication data');
check(str_contains($response->headers->get('Content-Disposition'),'attachment'),'Export is not a download');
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
