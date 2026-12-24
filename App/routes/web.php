<?php
use App\Http\Controllers\Account;
use App\Http\Controllers\Budget;
use App\Http\Controllers\Tools;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function(){
    Route::view('/login','auth')->name('login');
    Route::view('/register','auth',['register'=>true]);
    Route::view('/forgot-password','recovery')->name('password.request');
    Route::get('/reset-password/{token}',[Account::class,'resetForm'])->name('password.reset');
    Route::post('/forgot-password',[Account::class,'forgot'])->middleware('throttle:5,1,forgot');
    Route::post('/reset-password',[Account::class,'reset'])->middleware('throttle:6,1,reset');
    Route::middleware('throttle:12,1')->group(function(){
        Route::post('/login',[Account::class,'login']);
        Route::post('/register',[Account::class,'register']);
        Route::post('/demo',[Account::class,'demo']);
    });
});
Route::middleware(['auth','auth.session'])->group(function(){
    Route::get('/{page}',[Tools::class,'show'])->where('page','recurring|categories|alerts');
    Route::post('/tools/{task}',[Tools::class,'write'])->where('task','schedule|stop|skip|preferences|read|create-category|rename|retire|reactivate');
    Route::get('/settings',[Account::class,'settings']);
    Route::post('/settings/profile',[Account::class,'profile'])->middleware('throttle:8,1,profile');
    Route::post('/settings/password',[Account::class,'password'])->middleware('throttle:6,1,password');
    Route::post('/logout',[Account::class,'logout']);
    Route::get('/{page?}',[Budget::class,'show'])->where('page','plan|transactions|goals|reports|entry|manage-goal');
    Route::post('/{action}',[Budget::class,'write'])->where('action','plan|entry|delete|goal|save|archive|restore|edit-goal|delete-goal|remove-contribution');
});
