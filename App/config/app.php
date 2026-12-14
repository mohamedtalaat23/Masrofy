<?php
return [
    'name'=>'Masrofy', 'timezone'=>'Africa/Cairo', 'locale'=>'en',
    'env'=>env('APP_ENV','production'), 'debug'=>(bool)env('APP_DEBUG',false),
    'key'=>env('APP_KEY'), 'cipher'=>'AES-256-CBC', 'url'=>env('APP_URL','http://127.0.0.1:8000'),
    'demo'=>(bool)env('DEMO_ENABLED',false),
];
