<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MonthlyPlan extends Model {
    protected $fillable=['month_start','opening_piastres','reserve_piastres','reserve_label','extra_reserves'];
    protected $casts=['extra_reserves'=>'array'];
    public function entries(){ return $this->hasMany(Transaction::class); }
    public function contributions(){ return $this->hasMany(GoalContribution::class); }
}
