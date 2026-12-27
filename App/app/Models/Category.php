<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Category extends Model {
    public $timestamps=false;
    public function version(): string {
        return hash('sha256',serialize([$this->id,$this->name,(bool)$this->retired]));
    }
    public static function available($userId){
        return static::where(fn($q)=>$q->whereNull('user_id')->orWhere('user_id',$userId))->where('retired',false);
    }
    public const ICONS=['Food'=>'cup-hot','Transport'=>'bus-front','Books'=>'book','Entertainment'=>'film',
        'Shopping'=>'bag','Other'=>'three-dots','Allowance'=>'wallet2','Part-time work'=>'briefcase','Gift'=>'gift'];
}
