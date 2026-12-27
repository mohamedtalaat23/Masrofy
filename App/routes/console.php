<?php
use App\StudentDay;
use App\Models\User;
use Illuminate\Support\Facades\{Artisan,Cache,Schedule};

Artisan::command('masrofy:daily',function(){
    $this->callSilent('auth:clear-resets');
    $this->info('Expired demos removed: '.StudentDay::cleanup());
    User::chunkById(100,function($users){
        foreach($users as $user) StudentDay::sync($user);
    });
    Cache::forever('masrofy:last-maintenance',now()->toIso8601String());
});
Schedule::command('masrofy:daily')->hourly()->withoutOverlapping();
Artisan::command('masrofy:status',function(){
    $this->info('Mail transport: '.config('mail.default'));
    $this->info('Last successful maintenance: '.(Cache::get('masrofy:last-maintenance')??'No recorded run'));
});
