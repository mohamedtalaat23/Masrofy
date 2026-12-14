<?php
use App\Http\Controllers\Account;
use App\Http\Controllers\Budget;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function(){
    Route::view('/login','auth')->name('login');
    Route::view('/register','auth',['register'=>true]);
    Route::middleware('throttle:12,1')->group(function(){
        Route::post('/login',[Account::class,'login']);
        Route::post('/register',[Account::class,'register']);
        Route::post('/demo',[Account::class,'demo']);
    });
});
Route::middleware('auth')->group(function(){
    Route::post('/logout',[Account::class,'logout']);
    Route::get('/{page?}',[Budget::class,'show'])->where('page','plan|transactions|goals|reports|entry');
    Route::post('/{action}',[Budget::class,'write'])->where('action','plan|entry|delete|goal|save|archive|restore');
});
