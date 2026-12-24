<?php
namespace App;

class ExpenseCsv {
    public static function amount(int $piastres): string {
        return sprintf('%s%d.%02d',$piastres<0?'-':'',abs(intdiv($piastres,100)),abs($piastres%100));
    }

    public static function text(string $value): string {
        // CSV quoting alone does not stop a spreadsheet interpreting a formula.
        return preg_match('/^(?:[\t\r]|[ \t\r\n]*[=+@-])/',$value) ? "'".$value : $value;
    }

    public static function download(string $month,iterable $expenses){
        $filename='masrofy-expenses-'.substr($month,0,7).'.csv';
        return response()->stream(function() use ($expenses){
            $out=fopen('php://output','w');
            $ar=request()->cookie('masrofy_lang')==='ar';
            $labels=['Food'=>'أكل','Transport'=>'مواصلات','Books'=>'كتب','Entertainment'=>'ترفيه',
                'Shopping'=>'تسوّق','Other'=>'حاجات تانية'];
            fwrite($out,$ar?"\xEF\xBB\xBFالتاريخ,التصنيف,الوصف,المبلغ بالجنيه,من الاحتياطي\r\n":"Date,Category,Description,Amount (EGP),Uses reserve\r\n");
            foreach($expenses as $row){
                fputcsv($out,[
                    $row->entry_date,self::text($ar && !$row->category->user_id ? ($labels[$row->category->name]??$row->category->name) : $row->category->name),self::text($row->note??''),
                    self::amount($row->amount_piastres),$row->uses_reserve?($ar?'أيوه':'Yes'):($ar?'لأ':'No')
                ],',','"','',"\r\n");
            }
            fclose($out);
        },200,[
            'Content-Type'=>'text/csv; charset=UTF-8',
            'Content-Disposition'=>'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>'private, no-store',
        ]);
    }
}
