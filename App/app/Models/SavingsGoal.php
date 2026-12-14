<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SavingsGoal extends Model {
    protected $fillable=['name','target_piastres'];
    protected $casts=['archived_at'=>'datetime'];
    public function contributions(){ return $this->hasMany(GoalContribution::class); }
    public function isComplete(): bool {
        return $this->contributions->sum('amount_piastres') >= $this->target_piastres;
    }
}
