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
$visit = function (string $path, array $form=[]) use ($kernel, &$cookies) {
    Auth::forgetGuards();
    $request = Request::create('http://localhost'.$path, $form?'POST':'GET', $form, $cookies);
    $response = $kernel->handle($request);
    foreach ($response->headers->getCookies() as $cookie) $cookies[$cookie->getName()] = $cookie->getValue();
    $kernel->terminate($request, $response);
    if ($response->getStatusCode()!==($form?302:200)) throw new RuntimeException("Unexpected status at $path");
    if ($form) return;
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
$form = [];
foreach ($calculator->query("//form[@id='calculator']/input[@type='hidden']") as $input) {
    $form[$input->getAttribute('name')] = $input->getAttribute('value');
}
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
