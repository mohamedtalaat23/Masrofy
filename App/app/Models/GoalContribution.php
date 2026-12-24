<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class GoalContribution extends Model {
    use \Illuminate\Database\Eloquent\SoftDeletes;
    protected $fillable=['monthly_plan_id','amount_piastres','contributed_on','submission_key'];
}
