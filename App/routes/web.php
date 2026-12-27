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
Route::middleware(['auth','auth.session','cache.headers:private;no_store'])->group(function(){
    Route::get('/verify-email',[Account::class,'verificationNotice']);
    Route::get('/verify-email/{id}/{hash}',[Account::class,'verify'])->middleware(['signed:relative','throttle:12,1'])->name('verification.verify');
    Route::post('/verify-email/resend',[Account::class,'resend'])->middleware('throttle:3,1,verify');
    Route::get('/settings',[Account::class,'settings']);
    Route::post('/settings/profile',[Account::class,'profile'])->middleware('throttle:8,1,profile');
    Route::post('/settings/password',[Account::class,'password'])->middleware('throttle:6,1,password');
    Route::post('/settings/export',[Account::class,'export'])->middleware('throttle:6,1,export');
    Route::post('/settings/delete',[Account::class,'deleteAccount'])->middleware('throttle:4,1,delete-account');
    Route::post('/logout',[Account::class,'logout']);
    Route::middleware(\App\RequireVerifiedEmail::class)->group(function(){
        Route::get('/{page}',[Tools::class,'show'])->where('page','recurring|categories|alerts');
        Route::post('/tools/{task}',[Tools::class,'write'])->where('task','schedule|stop|skip|preferences|read|create-category|rename|retire|reactivate|limit');
        Route::get('/{page?}',[Budget::class,'show'])->where('page','plan|transactions|goals|reports|entry|manage-goal|limits');
        Route::post('/{action}',[Budget::class,'write'])->where('action','plan|entry|delete|goal|save|archive|restore|edit-goal|delete-goal|remove-contribution');
    });
});
