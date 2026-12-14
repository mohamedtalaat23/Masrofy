<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Category extends Model {
    public const ICONS=['Food'=>'cup-hot','Transport'=>'bus-front','Books'=>'book','Entertainment'=>'film',
        'Shopping'=>'bag','Other'=>'three-dots','Allowance'=>'wallet2','Part-time work'=>'briefcase','Gift'=>'gift'];
}
