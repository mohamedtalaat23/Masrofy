<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SavingsGoal extends Model {
    use \Illuminate\Database\Eloquent\SoftDeletes;
    protected $fillable=['name','target_piastres','deadline'];
    protected $casts=['archived_at'=>'datetime'];
    public function contributions(){ return $this->hasMany(GoalContribution::class); }
    public function version(): string {
        return hash('sha256',serialize([$this->id,$this->name,$this->deadline,$this->target_piastres,
            $this->contributions->sortBy('id')->pluck('amount_piastres','id')->all()]));
    }
    public function isComplete(): bool {
        return $this->contributions->sum('amount_piastres') >= $this->target_piastres;
    }
}
