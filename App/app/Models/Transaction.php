<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Transaction extends Model {
    protected $fillable=['category_id','amount_piastres','entry_date','note','uses_reserve','reserve_key','submission_key'];
    public function category(){ return $this->belongsTo(Category::class); }
    public function editVersion(): string {
        return $this->edit_version ?? $this->submission_key;
    }
}
