<?php
// Run with php tests/html.php. No external server or stored account is used.
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan, Auth, DB};

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    'database.connections.preview'=>['driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true],
    'session.driver'=>'array','cache.default'=>'array','app.demo'=>true,'app.debug'=>false,
    'app.key'=>'base64:'.base64_encode(random_bytes(32)),
]);
DB::setDefaultConnection('preview');
if (DB::connection()->getDatabaseName()!==':memory:' || Artisan::call('migrate',['--database'=>'preview','--force'=>true])) {
    throw new RuntimeException('Cannot initialize test database.');
}

$kernel = $app->make(Kernel::class);
$cookies = [];
$visit = function (string $path, array $form=[], ?int $expected=null) use ($kernel, &$cookies) {
    Auth::forgetGuards();
    $request = Request::create('http://localhost'.$path, $form?'POST':'GET', $form, $cookies);
    $response = $kernel->handle($request);
    foreach ($response->headers->getCookies() as $cookie) $cookies[$cookie->getName()] = $cookie->getValue();
    $kernel->terminate($request, $response);
    $expected ??= $form ? 302 : 200;
    if ($response->getStatusCode()!==$expected) throw new RuntimeException("Expected $expected at $path, got ".$response->getStatusCode());
    if ($form) return str_replace('http://localhost','',$response->headers->get('Location',''));
    $html = $response->getContent();
    if (preg_match('/<template data-(if|unless|each|include)=/', $html)) throw new RuntimeException("Incomplete rendering at $path");
    $doc = new DOMDocument();
    $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($doc);
    if (!$doc->getElementById('main') || $xpath->query("//form[@method='post'][count(input[@name='_token' and @value!=''])!=1]")->length) {
        throw new RuntimeException("Missing page or CSRF token at $path");
    }
    return $xpath;
};

foreach (['/register','/forgot-password','/reset-password/sample'] as $path) $visit($path);
$login = $visit('/login');
if (basename(view('auth')->getPath())!=='auth.html') throw new RuntimeException('Expected an HTML view.');
if ($login->query("//form[@action='/login' and @method='post']")->length!==1) {
    throw new RuntimeException('Expected the sign-in form used by the deployment check.');
}
$visit('/demo', ['_token'=>$login->evaluate("string(//form[@action='/demo']/input[@name='_token']/@value)")]);
foreach (['/', '/entry', '/entry?id=1', '/transactions', '/reports', '/reports?month=2026-11-01',
          '/plan','/goals','/goals?archive=1','/manage-goal?goal=1','/alerts','/categories','/recurring','/settings'] as $path) {
    $visit($path);
}
$alerts = $visit('/alerts');
$threshold = $alerts->query('//*[@id="levels.goal"]')->item(0);
if ($threshold?->getAttribute('aria-labelledby') !== 'alert-goal unit-goal' ||
    trim($alerts->evaluate('string(//*[@id="alert-goal"])')) !== 'Savings deadline' ||
    trim($alerts->evaluate('string(//*[@id="unit-goal"])')) !== 'days before') {
    throw new RuntimeException('Savings deadline and recurring thresholds need distinct accessible names.');
}
DB::enableQueryLog();
$calculator = $visit('/');
$ledgerReads = count(array_filter(DB::getQueryLog(), fn ($query) => str_contains($query['query'],'from "transactions"')));
DB::disableQueryLog();
DB::flushQueryLog();
if ($ledgerReads !== 1) throw new RuntimeException("Dashboard made $ledgerReads ledger reads instead of one.");
$hidden = static function (DOMXPath $page, string $form): array {
    $fields = [];
    foreach ($page->query("$form/input[@type='hidden']") as $input) {
        $fields[$input->getAttribute('name')] = $input->getAttribute('value');
    }
    return $fields;
};
$form = $hidden($calculator,"//form[@id='calculator']");
$note = 'Lunch & <b>tea</b> "[[free]]"';
DB::enableQueryLog();
$visit('/entry', $form + [
    'note'=>$note,'amount'=>'12.34','category'=>DB::table('categories')->where('name','Food')->value('id'),
]);
$categoryReads = count(array_filter(DB::getQueryLog(),
    fn ($query) => str_contains($query['query'], 'from "categories"')));
DB::disableQueryLog();
if ($categoryReads > 6) {
    throw new RuntimeException("Saving an expense made $categoryReads category queries, expected at most six.");
}
if ($visit('/transactions')->evaluate("string(//*[@data-note][1]/@data-note)")!==$note ||
    !str_contains($visit('/')->evaluate("string(//strong[@class='big'][1])"),'1,187.66')) {
    throw new RuntimeException('Expected safe round trip and updated balance.');
}
echo "PASS HTML views, forms, CSRF tokens, escaping and budget update with bounded category queries\n";

$create = "//form[@action='/tools/create-category']";
$visit('/tools/create-category', $hidden($visit('/categories'),$create) + ['name'=>'Gift','kind'=>'income']);
$categories = $visit('/categories');
if ($categories->evaluate("string($create//input[@name='name']/@value)") !== 'Gift' ||
    !$categories->query("$create//option[@value='income' and @selected]")->length) {
    throw new RuntimeException('A duplicate category must retain its name and type.');
}
foreach (['entry'=>'income','calculator'=>'expense'] as $id=>$kind) {
    $path = $id==='entry' ? '/entry' : '/';
    $selector = "//form[@id='$id']";
    $category = DB::table('categories')->insertGetId(['name'=>'Tutoring','kind'=>$kind,'user_id'=>Auth::id()]);
    $page = $visit($path);
    if (!$page->query("$selector//select[@name='category']//option[@value='$category']")->length) {
        throw new RuntimeException("Expected initial category on $id.");
    }
    DB::table('categories')->where('id',$category)->update(['retired'=>true]);
    $visit('/entry', $hidden($page,$selector) + ['amount'=>'33.22','date'=>'2026-12-22','category'=>(string)$category,'note'=>"Draft $id"]);
    $recovery = $visit($path);
    $select = "$selector//select[@name='category' and @required]";
    if (!$recovery->query("$select/option[1][@value='' and @disabled and @selected]")->length ||
        $recovery->query("$select//option[@selected]")->length !== 1 ||
        $recovery->evaluate("string($selector//input[@name='amount']/@value)") !== '33.22' ||
        $recovery->evaluate("string($selector//input[@name='note']/@value)") !== "Draft $id" ||
        DB::table('transactions')->where('note',"Draft $id")->exists()) {
        throw new RuntimeException("A stale category must require a new choice and preserve the $id draft.");
    }
    $replacement = DB::table('categories')->whereNull('user_id')->where('kind',$kind)->value('id');
    $visit('/entry', $hidden($recovery,$selector) + ['amount'=>'33.22','date'=>'2026-12-22','category'=>(string)$replacement,'note'=>"Draft $id"]);
    if (DB::table('transactions')->where('note',"Draft $id")->where('category_id',$replacement)->count() !== 1) {
        throw new RuntimeException("Expected the explicit replacement category for $id.");
    }
}
echo "PASS category creation draft and explicit reselection after an archived entry or calculator category\n";

$planId = DB::table('transactions')->where('note', $note)->value('monthly_plan_id');
for ($batch = 0; $batch < 10; $batch++) {
    $rows = [];
    for ($i = 0; $i < 100; $i++) {
        $rows[] = [
            'monthly_plan_id'=>$planId, 'category_id'=>1, 'entry_date'=>'2026-12-01',
            'amount_piastres'=>1, 'note'=>"History $batch-$i", 'submission_key'=>Illuminate\Support\Str::uuid(),
        ];
    }
    DB::table('transactions')->insert($rows);
}
DB::flushQueryLog();
DB::enableQueryLog();
$history = $visit('/transactions');
$queries = DB::getQueryLog();
DB::disableQueryLog();
$ledgerReads = count(array_filter($queries, fn ($query) => str_contains($query['query'],'from "transactions"')));
if ($history->query("//*[starts-with(@data-note,'History ')]")->length !== 1000 ||
    $ledgerReads !== 1 || count($queries) > 25) {
    throw new RuntimeException('Large transaction history must render all rows with one ledger read and bounded queries.');
}
echo "PASS large transaction history with a single ledger read\n";

$schedule = DB::table('schedules')->insertGetId(['user_id'=>Auth::id(),'category_id'=>1,
    'amount'=>100,'frequency'=>'monthly','starts'=>'2026-12-22','next_due'=>'2027-01-22']);
$due = DB::table('occurrences')->insertGetId(['schedule_id'=>$schedule,'due'=>'2026-12-22']);
foreach (['/entry'=>'/transactions', '/entry?occurrence='.$due=>'/recurring'] as $path=>$back) {
    if (!$visit($path)->query("//form[@id='entry']//a[@href='$back']")->length) {
        throw new RuntimeException("Expected cancellation from $path to return to $back.");
    }
}
echo "PASS ordinary and recurring entry cancellation routes\n";

$renameId = DB::table('categories')->insertGetId(['name'=>'Rent','kind'=>'expense','user_id'=>Auth::id()]);
$rename = "//form[@action='/tools/rename'][input[@name='id' and @value='$renameId']]";
$visit('/tools/rename', $hidden($visit('/categories'), $rename) + ['name'=>'Food']);
$categories = $visit('/categories');
$target = "rename-$renameId-name";
if ($categories->evaluate("string($rename//input[@name='name']/@value)") !== 'Food' ||
    !$categories->query("$rename//input[@id='$target' and @aria-invalid='true' and @aria-describedby='error-$target']")->length ||
    !$categories->query("//a[@data-error and @href='#$target']")->length ||
    $categories->query("$create//input[@aria-invalid='true']")->length ||
    DB::table('categories')->where('id',$renameId)->value('name') !== 'Rent') {
    throw new RuntimeException('A failed rename belongs to the original category, not the new-category form.');
}
$preferences = $hidden($visit('/alerts'), "//form[@action='/tools/preferences']");
$visit('/tools/preferences', $preferences + [
    'levels'=>['balance'=>'12','reserve'=>'15','due'=>'5','goal'=>'366','daily'=>'99'], 'enabled'=>['due'=>'1'],
]);
$rejected = $visit('/alerts');
if (!$rejected->query("//input[@id='levels.goal' and @value='366' and @aria-describedby='error-levels.goal']")->length ||
    !$rejected->query("//input[@id='levels.balance' and @value='12']")->length ||
    $rejected->query("//form[@action='/tools/preferences']//input[@checked]")->length !== 1 ||
    !$rejected->query("//input[@name='enabled[due]' and @checked]")->length) {
    throw new RuntimeException('Failed notification preferences must keep the draft and identify the invalid threshold.');
}
echo "PASS scoped category rename and notification preference recovery\n";

$planForm = "//form[@id='monthly-plan']";
$planValues = $hidden($visit('/plan'), $planForm);
$visit('/plan',$planValues + ['opening'=>'2000','reserve'=>'300','label'=>'0']);
if ($visit('/plan')->evaluate("string(//input[@id='label']/@value)") !== '0') {
    throw new RuntimeException('A literal zero is a valid reserve name.');
}
$currentPlan = DB::table('monthly_plans')->where('user_id',Auth::id())->where('month_start','2026-12-01');
foreach ([0, 2] as $remaining) {
    $currentPlan->update(['reserve_piastres'=>$remaining ? 30000 : 0,
        'extra_reserves'=>$remaining ? json_encode(['rfees'=>['name'=>'Fees','amount'=>2000]]) : null]);
    $entry = $hidden($visit('/entry'),"//form[@id='entry']");
    $expense = ['date'=>'2026-12-22','amount'=>'10','category'=>'1','reserve'=>'1','reserve_key'=>'rremoved'];
    $visit('/entry', $expense + $entry);
    $retry = $visit('/entry');
    if (!str_contains($retry->evaluate("string(//*[@role='alert'])"),'reserve is no longer available') ||
        $retry->query("//input[@id='use-reserve' and @checked]")->length) {
        throw new RuntimeException('A vanished reserve must require fresh consent, including when no reserves remain.');
    }
}
$visit('/entry', ['amount'=>'0','reserve_key'=>'rfees'] + $expense + $entry);
$retry = $visit('/entry');
if (!$retry->query("//input[@id='use-reserve' and @checked]")->length ||
    !$retry->query("//option[@value='rfees' and @selected]")->length) {
    throw new RuntimeException('Validation of another field must preserve an available reserve.');
}
echo "PASS zero reserve label, removed reserve recovery and valid selection retention\n";

$previousId = DB::table('monthly_plans')->where('user_id',Auth::id())->where('month_start','2026-11-01')->value('id');
$transaction = $hidden($visit('/entry'), "//form[@id='entry']");
DB::table('transactions')->insert([
    'monthly_plan_id'=>$previousId,'category_id'=>1,'entry_date'=>'2026-11-30',
    'amount_piastres'=>500,'submission_key'=>$transaction['key'],
]);
$visit('/entry', $transaction + ['date'=>'2026-12-22','amount'=>'20','category'=>'2']);
$retry = $visit('/entry');
if (!str_contains($retry->evaluate("string(//*[@role='alert'])"),'could not be saved') ||
    $hidden($retry, "//form[@id='entry']")['key']===$transaction['key'] ||
    DB::table('transactions')->where('submission_key',$transaction['key'])->count()!==1) {
    throw new RuntimeException('A transaction key reused across months must be rejected without a new write.');
}
$gift = $hidden($visit('/goals'), "(//form[@action='/save'])[1]");
$gift['key'] = DB::table('goal_contributions')->where('monthly_plan_id',$previousId)->value('submission_key');
$visit('/save', $gift + ['amount'=>'1']);
$retry = $visit('/goals');
if (!str_contains($retry->evaluate("string(//*[@role='alert'])"),'could not be saved') ||
    $hidden($retry, "(//form[@action='/save'])[1]")['key']===$gift['key'] ||
    DB::table('goal_contributions')->where('submission_key',$gift['key'])->count()!==1) {
    throw new RuntimeException('A contribution key reused across months must be rejected without a new write.');
}
echo "PASS cross-month submission key conflicts\n";

$deposit = $hidden($visit('/goals'), "(//form[@action='/save'])[1]");
$visit('/save', $deposit + ['amount'=>'1']);
$correction = $hidden($visit('/goals'), "(//details//form[@action='/save'])[1]");
DB::table('savings_goals')->where('id',$correction['goal'])->update(['name'=>'Changed target']);
$visit('/save', $correction + ['amount'=>'0.50']);
if (!str_contains($visit('/goals')->evaluate("string(//*[@role='alert'])"),'goal or savings changed') ||
    DB::table('goal_contributions')->where('id',$correction['id'])->value('amount_piastres')!==100) {
    throw new RuntimeException('A new goal identity must be reviewed before a pending correction.');
}
echo "PASS correction requires review of a renamed goal\n";

$lunchId = DB::table('transactions')->where('note','Campus lunch')->sole()->id;
$lunchPath = '/entry?id='.$lunchId;
$edit = $hidden($visit($lunchPath), "//form[@id='entry']");
$edit += ['date'=>'2026-12-22','amount'=>'9','category'=>'1'];
$scheduleId = DB::table('schedules')->insertGetId([
    'user_id'=>Auth::id(),'category_id'=>1,'amount'=>1000,'frequency'=>'daily',
    'starts'=>'2026-12-22','next_due'=>'2026-12-22',
]);
$visit('/recurring');
$occurrenceId = DB::table('occurrences')->where('schedule_id',$scheduleId)->value('id');
$scheduled = $hidden($visit('/entry?occurrence='.$occurrenceId), "//form[@id='entry']");
$scheduled += ['date'=>'2026-12-22','amount'=>'10','category'=>'1'];
$transactionCount = DB::table('transactions')->count();
$savings = DB::table('goal_contributions')->sum('amount_piastres');
$correction = $hidden($visit('/goals'), "(//details//form[@action='/save'])[1]");
foreach ([['/entry',$edit,'id'],['/save',$correction+['amount'=>'0.50'],'id'],['/entry',$scheduled,'occurrence']] as [$path,$fields,$field]) {
    $fields[$field]='';
    $visit($path,$fields,404);
    unset($fields[$field]);
    $visit($path,$fields,404);
    $fields['amount']='1e1';
    $visit($path,$fields,404);
}
if (DB::table('transactions')->count()!==$transactionCount || DB::table('goal_contributions')->sum('amount_piastres')!==$savings ||
    DB::table('occurrences')->where('id',$occurrenceId)->value('status')!=='pending') {
    throw new RuntimeException('Missing identifiers changed a balance or confirmed a schedule.');
}
echo "PASS missing edit, correction and occurrence identifiers cannot become new payments\n";

// With no Referer, Laravel's previous URL can belong to another tab.
$moviePath = '/entry?id='.DB::table('transactions')->where('note','Movie night')->sole()->id;
$visit($moviePath);
$draft = array_replace($edit,['amount'=>'2000','note'=>'Lunch draft']);
if ($visit($lunchPath,$draft)!==$lunchPath) {
    throw new RuntimeException('A rejected transaction must redirect to its own editor.');
}
// A different tab can also issue a GET while the redirect is in flight.
$movie = $visit($moviePath);
if ($movie->evaluate("string(//input[@name='note']/@value)")!=='Movie night' || $movie->query("//*[@role='alert']")->length) {
    throw new RuntimeException('A rejected edit or review appeared on an unrelated transaction.');
}
$retry = $visit($lunchPath);
if ($retry->evaluate("string(//input[@name='note']/@value)")!=='Lunch draft' || !$retry->query("//input[@name='review']")->length) {
    throw new RuntimeException('The correct transaction should still receive the draft and its review.');
}
$visit($lunchPath,$draft);
$currentPlan->increment('opening_piastres',1000);
$retry = $visit($lunchPath);
if ($retry->evaluate("string(//input[@name='amount']/@value)")!=='2000' || $retry->query("//input[@name='review']")->length ||
    !str_contains($retry->evaluate("string(//*[@role='alert'])"),'balance changed')) {
    throw new RuntimeException('A shortfall review cannot survive a changed balance. Keep the proposed purchase for review.');
}
$visit($lunchPath,$draft);
DB::table('transactions')->where('id',$lunchId)->update(['note'=>'Latest lunch','edit_version'=>Illuminate\Support\Str::uuid()]);
$latest = $visit($lunchPath);
if ($latest->evaluate("string(//input[@name='note']/@value)")!=='Latest lunch' || $latest->query("//input[@name='review']")->length ||
    !str_contains($latest->evaluate("string(//*[@role='alert'])"),'changed in another tab')) {
    throw new RuntimeException('An old draft was attached to a later edit version.');
}
$scheduled['amount']='0';
$visit('/recurring');
if ($visit('/entry',$scheduled)!=='/entry?occurrence='.$occurrenceId) {
    throw new RuntimeException('A rejected occurrence must keep its own identity.');
}
$visit('/entry?occurrence='.$occurrenceId);
echo "PASS no-referrer and interleaved recovery keep the right transaction, version and occurrence\n";

// Both submissions fail before either tab follows its redirect.
foreach ([[$lunchPath,$moviePath],['/entry','/entry']] as $pages) {
    foreach ([[0,1],[1,0]] as $order) {
        $forms=$redirects=[];
        foreach ($pages as $tab=>$path) {
            $forms[$tab]=$hidden($visit($path),"//form[@id='entry']");
        }
        foreach ($forms as $tab=>$fields) {
            $redirects[$tab]=$visit($pages[$tab],$fields+['amount'=>'1e1','category'=>'1','date'=>'2026-12-22','note'=>'Draft '.$tab]);
        }
        foreach ($order as $tab) {
            $retry=$visit($redirects[$tab]);
            if ($retry->evaluate("string(//input[@name='note']/@value)")!=='Draft '.$tab || !$retry->query("//*[@role='alert']")->length) {
                throw new RuntimeException('A second rejected edit displaced the validation result for '.$pages[$tab]);
            }
        }
    }
}
echo "PASS two rejected edits or new entries return to their own tabs in either redirect order\n";

// Changes between a validation error and the next render must not issue a fresh version for the old draft.
$category = $hidden($visit('/categories'),$rename);
$visit('/tools/rename',$category+['name'=>'Food']);
DB::table('categories')->where('id',$renameId)->update(['name'=>'Room']);
$changed = $visit('/categories');
$renameValue=$changed->evaluate("string($rename//input[@name='name']/@value)");

$limit = "//form[@action='/tools/limit'][input[@name='category' and @value='1']]";
$limitFields=$hidden($visit('/limits'),$limit);
$visit('/tools/limit',$limitFields+['amount'=>'5.555']);
DB::table('category_limits')->insert(['category_id'=>1,'monthly_plan_id'=>$currentPlan->value('id'),'amount_piastres'=>5000]);
$changed=$visit('/limits');
$limitValue=$changed->evaluate("string($limit//input[@name='amount']/@value)");

$correctionSelector="(//details//form[@action='/save'])[1]";
foreach (['current'=>[200,'2.00'],'legacy'=>[300,'3.00']] as $version=>[$piastres,$expectedAmount]) {
    $fields=$hidden($visit('/goals'),$correctionSelector);
    if ($version==='legacy') unset($fields['goal_version']);
    $visit('/save',$fields+['amount'=>'99999999']);
    DB::table('goal_contributions')->where('id',$fields['id'])->update(['amount_piastres'=>$piastres]);
    $changed=$visit('/goals');
    $giftValue=$changed->evaluate("string($correctionSelector//input[@name='amount']/@value)");
    if ($giftValue!==$expectedAmount) {
        throw new RuntimeException("Stale correction draft $giftValue shown in place of $expectedAmount.");
    }
}
if ($renameValue!=='Room' || $limitValue!=='50.00') {
    throw new RuntimeException("Stale drafts on fresh versions. Category $renameValue, limit $limitValue.");
}
echo "PASS changed categories, limits and savings invalidate rejected drafts\n";

// A schedule can be created after the options list has already been read.
$owner = Auth::id();
$inserted = false;
DB::listen(function ($query) use (&$inserted,$owner) {
    if ($inserted || !str_contains($query->sql,'from "categories"') || !str_contains($query->sql,'"retired"')) return;
    $inserted = true;
    $category = DB::table('categories')->insertGetId(['name'=>'New allowance','kind'=>'income','user_id'=>$owner]);
    DB::table('schedules')->insert([
        'user_id'=>$owner,'category_id'=>$category,'amount'=>111,'frequency'=>'daily',
        'starts'=>'2026-12-30','next_due'=>'2026-12-30',
    ]);
});
$recurring = $visit('/recurring');
if (!$inserted || !str_contains($recurring->evaluate("string(//main)"),'New allowance')) {
    throw new RuntimeException('Schedule descriptions must come from the same read as their categories.');
}
echo "PASS concurrently created recurring category and schedule\n";
