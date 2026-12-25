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
$visit('/demo', ['_token'=>$login->evaluate("string(//form[@action='/demo']/input[@name='_token']/@value)")]);
foreach (['/', '/entry', '/entry?id=1', '/transactions', '/reports', '/reports?month=2026-11-01',
          '/plan','/goals','/goals?archive=1','/manage-goal?goal=1','/alerts','/categories','/recurring','/settings'] as $path) {
    $visit($path);
}
$calculator = $visit('/');
$form = [];
foreach ($calculator->query("//form[@id='calculator']/input[@type='hidden']") as $input) {
    $form[$input->getAttribute('name')] = $input->getAttribute('value');
}
$note = 'Lunch & <b>tea</b> "[[free]]"';
$visit('/entry', $form + [
    'note'=>$note,'amount'=>'12.34','category'=>DB::table('categories')->where('name','Food')->value('id'),
]);
if ($visit('/transactions')->evaluate("string(//*[@data-note][1]/@data-note)")!==$note ||
    !str_contains($visit('/')->evaluate("string(//strong[@class='big'][1])"),'1,187.66')) {
    throw new RuntimeException('Expected safe round trip and updated balance.');
}
echo "PASS HTML views, forms, CSRF tokens, escaping and budget update\n";
