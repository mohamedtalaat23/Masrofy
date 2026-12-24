<?php
use App\StudentDay;
use App\Models\User;
use Illuminate\Support\Facades\{Artisan,Schedule};

Artisan::command('masrofy:daily',function(){
    $this->info('Expired demos removed: '.StudentDay::cleanup());
    User::chunkById(100,function($users){
        foreach($users as $user) StudentDay::sync($user);
    });
});
Schedule::command('masrofy:daily')->hourly()->withoutOverlapping();
