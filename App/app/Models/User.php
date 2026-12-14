<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class User extends Authenticatable {
    protected $fillable=['name','email','password'];
    protected $hidden=['password'];
    public function plans(){ return $this->hasMany(MonthlyPlan::class); }
    public function goals(){ return $this->hasMany(SavingsGoal::class); }
}
