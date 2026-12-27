<?php
namespace App\Http;

use Illuminate\Http\Request;

final class BudgetInput {
    public const MAX_EXTRA_RESERVES=40;
    public const MONEY=['required','string','regex:/^\d{1,8}(\.\d{1,2})?$/D'];

    // Request::integer() would accept the numeric prefix of a malformed ID.
    public static function id(Request $request,string $field='id'): ?int {
        $value=$request->input($field);
        if(!is_int($value) && !is_string($value)) return null;
        $id=filter_var($value,FILTER_VALIDATE_INT);
        return $id>0 ? $id : null;
    }
}
