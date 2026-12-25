<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class User extends Authenticatable {
    protected $fillable=['name','email','password'];
    protected $casts=['alert_preferences'=>'array','is_demo'=>'boolean','email_verified_at'=>'datetime','verification_required'=>'boolean'];
    protected $hidden=['password'];
    public function plans(){ return $this->hasMany(MonthlyPlan::class); }
    public function goals(){ return $this->hasMany(SavingsGoal::class); }
}
